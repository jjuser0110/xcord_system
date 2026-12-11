<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BankSetting;
use App\Models\Bank;
use App\Models\Country;
use App\Models\Purpose;
use App\Models\Transaction;
use App\Models\BankPhoneNumber;
use App\Models\BankSnapshot;
use App\Models\BankSettingMove;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Traits\CountryScopeTrait;
use App\Traits\HasMonthlySummary;
use Carbon\Carbon;

class BankSettingController extends Controller
{
    use CountryScopeTrait;
    use HasMonthlySummary;

    public function __construct()
    {
        // Apply the check to actions that modify data or amounts
        $this->middleware(\App\Http\Middleware\CheckSnapshotRunning::class)
            ->only(['store', 'update', 'updateAmount', 'destroy', 'move']);

        $this->middleware(function ($request, $next) {
            if (auth()->check()) {
                if (auth()->user()->role_id !== 1) {
                    return redirect()->route('home')
                        ->with('error', 'Unauthorized action. Only superadmin can access this page.');
                }
            }
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $query = BankSetting::with(['bank', 'country', 'phoneNumbers', 'moves.fromCountry', 'moves.toCountry', 'moves.movedBy']);
        $this->scopeByCountry($query);
        $bank_settings = $query->ordered()->get();

        // Companies an account can be moved to: other active companies with the same currency
        $moveTargets = Country::where('is_active', 1)->orderBy('name')->get()->groupBy('currency_code');

        // Get purposes matching country session context for the amount-adjustment modal
        $activeCountryId = session('active_country_id');
        $purposesQuery = Purpose::query();
        if ($activeCountryId && $activeCountryId !== 'no') {
            $purposesQuery->where(function ($q) use ($activeCountryId) {
                $q->where('is_global', true)
                  ->orWhereHas('countries', function ($sub) use ($activeCountryId) {
                      $sub->where('countries.id', $activeCountryId);
                  });
            });
        }
        $purposes = $purposesQuery->where('is_active', 1)->get();

        return view('bank_setting.index', compact('bank_settings', 'purposes', 'moveTargets'));
    }

    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'required|integer|distinct',
        ]);

        $ids = array_map('intval', $validated['ids']);

        // Only accounts visible in the current country scope may be rearranged
        $query = BankSetting::whereIn('id', $ids);
        $this->scopeByCountry($query);
        $bankSettings = $query->get();

        if ($bankSettings->count() !== count($ids)) {
            return redirect()->route('bank_setting.index')
                ->with('error', 'The bank account list has changed. Please refresh the page and try again.');
        }

        // Reuse the existing sort_order slots of these accounts so accounts in other countries keep their place
        $slots = $bankSettings->pluck('sort_order')->sortDesc()->values();

        DB::transaction(function () use ($ids, $slots) {
            foreach ($ids as $index => $id) {
                BankSetting::where('id', $id)->update(['sort_order' => $slots[$index]]);
            }
        });

        return redirect()->route('bank_setting.index')
            ->with('success', 'Bank account arrangement saved successfully.');
    }

    /**
     * Move a bank account, with all of its history, to another company that uses the same currency.
     * The account belongs to one company at a time and can be moved back later the same way.
     */
    public function move(Request $request, BankSetting $bank_setting)
    {
        $validated = $request->validate([
            'to_country_id' => 'required|integer|exists:countries,id',
            'remark'        => 'nullable|string|max:1000',
        ]);

        $from = $bank_setting->country;
        $to   = Country::where('id', $validated['to_country_id'])->where('is_active', 1)->first();

        if (!$to || !$from || $to->id == $from->id) {
            return redirect()->route('bank_setting.index')->with('error', 'Please choose a different, active company.');
        }

        if (strtoupper($to->currency_code) !== strtoupper($from->currency_code)) {
            return redirect()->route('bank_setting.index')
                ->with('error', 'An account can only move to a company with the same currency (' . $from->currency_code . ').');
        }

        $move = DB::transaction(function () use ($bank_setting, $from, $to, $validated) {
            $account = BankSetting::where('id', $bank_setting->id)->lockForUpdate()->firstOrFail();
            $oldBank = $account->bank; // withTrashed relation

            // Each company has its own bank list: reuse the same bank in the new company, or copy it there
            $newBank = Bank::where('country_id', $to->id)
                ->where('short_name', $oldBank->short_name ?? '')
                ->first();

            if (!$newBank) {
                $newBank = Bank::create([
                    'bank_name'     => $oldBank->bank_name ?? 'Bank',
                    'short_name'    => $oldBank->short_name ?? 'BANK',
                    'country_id'    => $to->id,
                    'created_by_id' => Auth::id(),
                    'is_active'     => 1,
                ]);
            }

            $account->update([
                'country_id' => $to->id,
                'bank_id'    => $newBank->id,
            ]);

            // The account's whole history follows it (soft-deleted rows included)
            $txCount = DB::table('transactions')->where('bank_setting_id', $account->id)->update(['country_id' => $to->id]);
            foreach (['bank_logs', 'bank_snapshots', 'provider_settlements', 'merchant_settlements'] as $table) {
                DB::table($table)->where('bank_setting_id', $account->id)->update(['country_id' => $to->id]);
            }

            // Purposes used by this account stay selectable in the new company
            $purposeIds = DB::table('transactions')
                ->where('bank_setting_id', $account->id)
                ->distinct()
                ->pluck('purpose_id');
            Purpose::whereIn('id', $purposeIds)->where('is_global', false)->get()
                ->each(fn ($purpose) => $purpose->countries()->syncWithoutDetaching([$to->id]));

            return BankSettingMove::create([
                'bank_setting_id'   => $account->id,
                'from_country_id'   => $from->id,
                'to_country_id'     => $to->id,
                'from_bank_id'      => $oldBank->id ?? null,
                'to_bank_id'        => $newBank->id,
                'balance'           => $account->amount,
                'transaction_count' => $txCount,
                'remark'            => $validated['remark'] ?? null,
                'moved_by_id'       => Auth::id(),
            ]);
        });

        return redirect()->route('bank_setting.index')->with('success',
            'Bank account (' . $bank_setting->owner_name . ') moved from ' . $from->label . ' to ' . $to->label
            . ' with ' . $move->transaction_count . ' transaction(s). Balance ' . number_format($move->balance, 2) . '.');
    }

    public function active(BankSetting $bank_setting)
    {
        $bank_setting->update(['is_active' => 1]);

        return redirect()->route('bank_setting.index')
            ->with('success', 'Bank account (' . $bank_setting->owner_name . ') has been activated.');
    }

    public function inactive(BankSetting $bank_setting)
    {
        // Inactive only hides the account from Add Transaction; its records stay visible everywhere else
        $bank_setting->update(['is_active' => 0]);

        return redirect()->route('bank_setting.index')
            ->with('success', 'Bank account (' . $bank_setting->owner_name . ') has been deactivated.');
    }

    public function create()
    {
        $query = Bank::with('country');
        $this->scopeByCountry($query);
        $banks = $query->get();

        $query = Country::where('is_active', 1);
        $this->scopeByCountry($query, 'id');
        $countries = $query->get();

        return view('bank_setting.create', compact('banks', 'countries'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'bank_id'                => 'required|exists:banks,id',
            'country_id'             => 'required|exists:countries,id',
            'owner_name'             => 'required|string|max:255',
            'capital'                => 'required|numeric|min:0',
            'color'                  => 'required|string|max:50',
            'phones'                 => 'nullable|array',
            'phones.*.telco'         => 'required_with:phones.*.phone_number|nullable|string|in:HOTLINK,UMOBILE,DIGI,TUNETALK,XOX,REDONE',
            'phones.*.phone_number'  => 'nullable|string|max:50',
            'phones.*.expired_date'  => 'required_with:phones.*.phone_number|nullable|date',
        ]);

        DB::transaction(function () use ($validated, $request) {
            // 1. Create Bank Setting
            $bankSetting = BankSetting::create([
                'bank_id'       => $validated['bank_id'],
                'country_id'    => $validated['country_id'],
                'owner_name'    => $validated['owner_name'],
                'capital'       => $validated['capital'],
                'amount'        => $validated['capital'], // Capital same as bank amount initially
                'color'         => $validated['color'],
                'created_by_id' => Auth::id(),
                'is_active'     => 1,
                'sort_order'    => BankSetting::withTrashed()->max('sort_order') + 1, // New account goes on top
            ]);

            // 2. Save Phone Numbers if provided
            if (!empty($validated['phones'])) {
                foreach ($validated['phones'] as $phoneData) {
                    if (!empty($phoneData['phone_number'])) {
                        BankPhoneNumber::create([
                            'bank_setting_id' => $bankSetting->id,
                            'telco'           => $phoneData['telco'],
                            'phone_number'    => $phoneData['phone_number'],
                            'expired_date'    => $phoneData['expired_date'],
                        ]);
                    }
                }
            }

            // 3. Create Opening Balance Transaction Log
            $openingPurpose = Purpose::where('title', 'Opening Balance')->first();
            $txDate = Carbon::now();
            $closingMonth = $txDate->format('Y-m');

            Transaction::create([
                'transaction_no'     => 'TRX-OP-' . strtoupper(uniqid()),
                'transaction_date'   => $txDate,
                'country_id'         => $bankSetting->country_id,
                'bank_setting_id'    => $bankSetting->id,
                'type'               => 'adjustment',
                'transfer_direction' => '+',
                'amount'             => $bankSetting->capital,
                'start_balance'      => 0,
                'end_balance'        => $bankSetting->capital,
                'purpose_id'         => $openingPurpose ? $openingPurpose->id : 1,
                'remark_1'           => 'Opening Balance Capital Initialization',
                'closing_month'      => $closingMonth,
                'created_by_id'      => Auth::id(),
            ]);

            $this->refreshMonthlySummary($bankSetting->id, $closingMonth);
            //$this->updateTodaySnapshot($bankSetting);
        });

        return redirect()->route('bank_setting.index')->withSuccess('Bank account setting created successfully.');
    }

    public function edit(BankSetting $bank_setting)
    {
        $query = Bank::with('country');
        $this->scopeByCountry($query);
        $banks = $query->get();

        $query = Country::where('is_active', 1);
        $this->scopeByCountry($query, 'id');
        $countries = $query->get();

        $bank_setting->load('phoneNumbers');

        return view('bank_setting.create', compact('bank_setting', 'banks', 'countries'));
    }

    public function update(Request $request, BankSetting $bank_setting)
    {
        // Restriction enforcement: Cannot update bank, country, owner name, and capital
        $validated = $request->validate([
            'color'                  => 'required|string|max:50',
            'phones'                 => 'nullable|array',
            'phones.*.telco'         => 'required_with:phones.*.phone_number|nullable|string|in:HOTLINK,UMOBILE,DIGI,TUNETALK,XOX,REDONE',
            'phones.*.phone_number'  => 'nullable|string|max:50',
            'phones.*.expired_date'  => 'required_with:phones.*.phone_number|nullable|date',
        ]);

        DB::transaction(function () use ($validated, $bank_setting, $request) {
            // Update only allowed fields (color status)
            $bank_setting->update([
                'color' => $validated['color']
            ]);

            // Sync/Replace phone numbers
            $bank_setting->phoneNumbers()->delete();
            if (!empty($validated['phones'])) {
                foreach ($validated['phones'] as $phoneData) {
                    if (!empty($phoneData['phone_number'])) {
                        BankPhoneNumber::create([
                            'bank_setting_id' => $bank_setting->id,
                            'telco'           => $phoneData['telco'],
                            'phone_number'    => $phoneData['phone_number'],
                            'expired_date'    => $phoneData['expired_date'],
                        ]);
                    }
                }
            }
        });

        return redirect()->route('bank_setting.index')->withSuccess('Bank account setting updated successfully.');
    }

    public function updateAmount(Request $request, BankSetting $bank_setting)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'remark' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated, $bank_setting) {
            $oldBalance = $bank_setting->amount;
            $newBalance = $validated['amount'];
            $difference = $newBalance - $oldBalance;
            $direction = $difference >= 0 ? '+' : '-';

            // Update bank amount tracker
            $bank_setting->update(['amount' => $newBalance]);
            //$this->updateTodaySnapshot($bank_setting);

            // Default remark if empty
            $remarkText = !empty(trim($validated['remark'])) ? $validated['remark'] : 'Manual Balance Adjustment';

            $txDate = Carbon::now();
            $closingMonth = $txDate->format('Y-m');

            Transaction::create([
                'transaction_no'     => 'TRX-ADJ-' . strtoupper(uniqid()),
                'transaction_date'   => $txDate,
                'country_id'         => $bank_setting->country_id,
                'bank_setting_id'    => $bank_setting->id,
                'type'               => 'adjustment',
                'transfer_direction' => $direction,
                'amount'             => abs($difference),
                'start_balance'      => $oldBalance,
                'end_balance'        => $newBalance,
                'purpose_id'         => 2,
                'remark_1'           => $remarkText,
                'closing_month'      => $closingMonth,
                'created_by_id'      => Auth::id(),
            ]);
            $this->refreshMonthlySummary($bank_setting->id, $closingMonth);
        });

        return back()->withSuccess('Bank amount updated successfully.');
    }

    public function destroy(BankSetting $bank_setting)
    {
        // Check if there are any transactions that do NOT have purpose_id equal to 1
        $hasOtherTransactions = $bank_setting->transactions()
            ->where('purpose_id', '!=', 1)
            ->exists();

        if ($hasOtherTransactions) {
            return redirect()->route('bank_setting.index')
                ->with('error', 'Cannot delete this bank setting because it contains other transaction records.');
        }

        DB::transaction(function () use ($bank_setting) {
            // Delete the opening balance transaction(s) (purpose_id = 1)
            $bank_setting->transactions()->delete();

            // Delete associated phone numbers
            $bank_setting->phoneNumbers()->delete();

            DB::table('bank_monthly_summaries')->where('bank_setting_id', $bank_setting->id)->delete();

            // Delete the bank setting itself
            $bank_setting->delete();
        });

        return redirect()->route('bank_setting.index')->withSuccess('Bank account setting deleted successfully.');
    }

    protected function updateTodaySnapshot(BankSetting $bankSetting)
    {
        BankSnapshot::updateOrCreate(
            [
                'bank_setting_id' => $bankSetting->id,
                'snapshot_date'   => Carbon::today()->toDateString(),
            ],
            [
                'country_id'      => $bankSetting->country_id,
                'capital'         => $bankSetting->amount,
            ]
        );
    }
}
