<?php

namespace App\Http\Controllers;

use App\Models\BankSetting;
use App\Models\BankSnapshot;
use App\Models\Country;
use App\Models\Purpose;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;

// Master Setting just open for superadmin
class CountryController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if (auth()->check()) {
                if (auth()->user()->role_id !== 1) {
                    return redirect()->route('home')
                        ->with('error', 'Unauthorized action. Only superadmin can access this page.');
                }
            }
            return $next($request);
        })->except(['switch']); // switch checks its own access: staff may switch between their companies
    }

    public function index()
    {
        $countries = Country::all();
        return view('country.index', compact('countries'));
    }

    public function create()
    {
        return view('country.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            // Two companies may share a currency (e.g. two MYR companies), so the name tells them apart
            'name' => ['required', 'string', 'max:255', Rule::unique('countries', 'name')->whereNull('deleted_at')],
            'currency_code' => 'required|string|max:255',
        ]);

        Country::create([
            'name' => $validated['name'],
            'currency_code' => $validated['currency_code'],
            'created_by_id' => Auth::id(),
        ]);

        return redirect()->route('country.index')->withSuccess('Country created successfully.');
    }

    public function show(string $id)
    {
        //
    }

    public function edit(Country $country)
    {
        return view('country.create')->with('country',$country);
    }

    public function update(Request $request, Country $country)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('countries', 'name')->ignore($country->id)->whereNull('deleted_at')],
            'currency_code' => 'required|string|max:255',
        ]);

        $country->update($validated);

        return redirect()->route('country.index')->withSuccess('Country updated successfully.');
    }

    public function destroy(Country $country)
    {
        $hasUsers = $country->users()->exists();
        $hasBanks = $country->banks()->exists();
        $hasBankSettings = BankSetting::where('country_id', $country->id)->exists();

        // Check if any purposes are linked to this country via the pivot table
        $hasPurposes = $country->purposes()->exists();

        $hasTransactions = Transaction::where('country_id', $country->id)->exists();
        $hasBankSnapshots = BankSnapshot::where('country_id', $country->id)->exists();
        //$hasBankLogs = \App\Models\BankLog::where('country_id', $country->id)->exists();

        if ($hasUsers || $hasBanks || $hasBankSettings || $hasPurposes || $hasTransactions || $hasBankSnapshots) {
            return redirect()->route('country.index')
                ->with('error', 'Cannot delete this country because it has linked records (users, banks, purposes, transactions, etc.).');
        }

        // Proceed with soft delete if no relations exist
        $country->delete();

        return redirect()->route('country.index')->withSuccess('Data deleted successfully.');
    }

    public function switch($id)
    {
        $user = Auth::user();
        $allowed = $user->allowedCountryIds(); // null = Super Admin, sees everything

        // Handle "See All" selection (staff: all of *their* companies)
        if ($id === 'no') {
            if ($allowed !== null && count($allowed) < 2) {
                abort(403, 'Unauthorized action.');
            }

            session([
                'active_country_id'   => 'no',
                'active_country_code' => 'ALL',
                'active_country_name' => $allowed === null ? 'All Countries' : 'All My Companies'
            ]);

            return redirect($this->stayOnPage())->with('success', 'Switched context to All Countries');
        }

        // Handle normal country switch
        $country = Country::where('id', $id)->where('is_active', 1)->firstOrFail();

        if (!$user->canViewCountry($country->id)) {
            abort(403, 'Unauthorized action.');
        }

        session([
            'active_country_id'   => $country->id,
            'active_country_code' => $country->currency_code,
            'active_country_name' => $country->name
        ]);

        return redirect($this->stayOnPage())->with('success', 'Switched context to ' . $country->label);
    }

    /**
     * After switching company, stay on the page the user was on.
     * A page about one record (edit / log / view of a bank account etc.) belongs to the old company,
     * so go to that module's list instead. Falls back to the dashboard.
     */
    private function stayOnPage(): string
    {
        $previous = url()->previous();
        $home = route('home');

        $parts = parse_url($previous);
        $appHost = parse_url(url('/'), PHP_URL_HOST);
        if (!$parts || ($parts['host'] ?? $appHost) !== $appHost) {
            return $home;
        }

        $path = '/' . trim($parts['path'] ?? '', '/');
        if ($path === '/' || str_starts_with($path, '/country/switch') || $path === '/login') {
            return $home;
        }

        // e.g. /bank_setting/edit/5, /transaction/log/3 -> /bank_setting/index, /transaction/index
        if (preg_match('#^/([a-z_]+)/(?!index\b)[a-z_\-]+/\d+#i', $path, $m) || preg_match('#^/([a-z_]+)/\d+#i', $path, $m)) {
            return url($m[1] . '/index');
        }

        // Keep filters (month, date...), but drop ones pointing at a single bank account
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, fn ($key) => stripos($key, 'bank_setting') === false && $key !== 'country', ARRAY_FILTER_USE_KEY);

        return url($path) . ($query ? '?' . http_build_query($query) : '');
    }
}
