<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BankPhoneNumber;
use App\Traits\CountryScopeTrait;
use Illuminate\Support\Facades\Auth;

class BankPhoneNumberController extends Controller
{
    use CountryScopeTrait;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (auth()->check()) {
                $user = auth()->user();
                $roleName = optional($user->role)->name;

                $isSuperAdmin = ($user->role_id === 1 || $roleName === 'superadmin');
                $isCompanyStaff = ($roleName === 'company_staff');

                if (!$isSuperAdmin && !$isCompanyStaff) {
                    return redirect()->route('bank_phone_number.index')
                        ->with('error', 'Unauthorized action. Staff viewers have read-only access.');
                }
            }
            return $next($request);
        })->only(['edit', 'update']);
    }

    public function index(Request $request)
    {
        $query = BankPhoneNumber::with(['bankSetting.bank', 'bankSetting.country']);

        // Same company rules as every other page (staff only see their allowed companies)
        $query->whereHas('bankSetting', function ($q) {
            $this->scopeByCountry($q);
        });

        $phoneNumbers = $query->latest()->paginate(50);

        return view('bank_phone_number.index', compact('phoneNumbers'));
    }

    public function edit(BankPhoneNumber $bank_phone_number)
    {
        return view('bank_phone_number.edit', compact('bank_phone_number'));
    }

    public function update(Request $request, BankPhoneNumber $bank_phone_number)
    {
        $request->validate([
            'telco'        => 'required|string|in:HOTLINK,UMOBILE,DIGI,TUNETALK,XOX,REDONE',
            'phone_number' => 'nullable|string|max:50',
            'expired_date' => 'required_with:phone_number|nullable|date',
        ]);

        $bank_phone_number->update([
            'telco'        => $request->telco,
            'phone_number' => $request->phone_number,
            'expired_date' => $request->expired_date,
        ]);

        $page = $request->input('page', 1);

        return redirect()->route('bank_phone_number.index', ['page' => $page])->with('success', 'Bank phone number updated successfully.');
    }
}
