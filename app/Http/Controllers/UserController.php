<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Role;
use App\Models\User;
use App\Traits\CountryScopeTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Bouncer;
use Illuminate\Support\Facades\Auth;

// TODO
class UserController extends Controller
{
    use CountryScopeTrait;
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
        });
    }

    public function index(Request $request)
    {
        $status = $request->input('status', 'all');

        $query = User::with('country')->where('id', '!=', 2)->whereHas('role', function ($q) {
                    $q->whereIn('name', ['company_staff', 'staff_viewer']);
                });
        $this->scopeByCountry($query);

        if ($status === 'active') {
            $query->where('is_active', 1);
        } elseif ($status === 'inactive') {
            $query->where(function ($q) {
                $q->where('is_active', '!=', 1)->orWhereNull('is_active');
            });
        } else {
            $status = 'all';
        }

        $users = $query->latest()->get();

        return view('user.index')->with('users', $users)->with('status', $status);
    }

    public function toggleStatus(User $user)
    {
        if ($user->id === Auth::id()) {
            return redirect()->back()->with('error', 'You cannot deactivate your own account.');
        }

        $user->is_active = $user->is_active == 1 ? 0 : 1;
        $user->save();

        $message = $user->is_active == 1
            ? 'User ' . $user->username . ' activated successfully.'
            : 'User ' . $user->username . ' deactivated successfully. They can no longer log in.';

        return redirect()->back()->withSuccess($message);
    }

    public function create()
    {
        $disableCountry = false;
        $countries = $this->getScopedCountriesForForm($disableCountry);

        $roles = Bouncer::role()->whereIn('name', ['company_staff', 'staff_viewer'])->get();

        //$companyStaffRole = Bouncer::role()->where('name', 'company_staff')->first();

        $allCountries = Country::where('is_active', 1)->orderBy('name')->get();
        $viewCountryIds = [];

        return view('user.create', compact('countries', 'disableCountry', 'roles', 'allCountries', 'viewCountryIds'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'       => 'nullable|string|max:255',
            'username'   => 'required|string|unique:users,username',
            'email'      => 'nullable|email|unique:users,email',
            'password'   => 'required|string|min:6',
            'role_id'    => 'required|integer|exists:roles,id',
            'country_id' => 'required|exists:countries,id',
            'view_country_ids'   => 'nullable|array',
            'view_country_ids.*' => 'integer|exists:countries,id',
        ]);

        //$companyStaffRole = Role::getCompanyStaffRoleId();
        $user = User::create([
            'name'       => $validated['name'] ?? null,
            'username'   => $validated['username'],
            'email'      => $validated['email'] ?? null,
            'password'   => Hash::make($validated['password']),
            'role_id'    => $validated['role_id'],
            'country_id' => $validated['country_id'],
            'is_active'  => 1,
            'is_banned'  => 0,
        ]);

        $role = Bouncer::role()->find($validated['role_id']);
        if ($role) {
            $user->assign($role);
        }

        $this->syncViewCountries($user, $validated);

        return redirect()->route('user.index')->withSuccess('User created successfully.');
    }

    public function show(string $id)
    {
        //
    }

    public function edit(User $user)
    {
        // disabled country for editing
        $selectedCountryId = $user->country->id;
        $myrCountry = Country::find($selectedCountryId);
        $countries = $myrCountry ? collect([$myrCountry]) : collect();
        $disableCountry = true;

        //$companyStaffRole = Bouncer::role()->where('name', 'company_staff')->first();
        $roles = Bouncer::role()->whereIn('name', ['company_staff', 'staff_viewer'])->get();

        $allCountries = Country::where('is_active', 1)->orderBy('name')->get();
        $viewCountryIds = $user->countries()->pluck('countries.id')->all();

        return view('user.create', compact('user', 'countries', 'disableCountry', 'roles', 'allCountries', 'viewCountryIds'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'       => 'nullable|string|max:255',
            'username'   => 'required|string|unique:users,username,' . $user->id,
            'email'      => 'nullable|email|unique:users,email,' . $user->id,
            'password'   => 'nullable|string|min:6',
            'role_id'    => 'required|integer|exists:roles,id',
            'country_id' => 'required|exists:countries,id',
            'view_country_ids'   => 'nullable|array',
            'view_country_ids.*' => 'integer|exists:countries,id',
        ]);

        //$companyStaffRole = Role::getCompanyStaffRoleId();
        $user->update([
            'name'       => $validated['name'] ?? null,
            'username'   => $validated['username'],
            'email'      => $validated['email'] ?? null,
            'role_id'    => $validated['role_id'],
            'country_id' => $validated['country_id'],
        ]);

        $this->syncViewCountries($user, $validated);

        if ($request->filled('password')) {
            $user->update([
                'password' => Hash::make($request->password)
            ]);
        }

        $user->retract($user->getRoles());
        $role = Bouncer::role()->find($request->role_id);
        if ($role) {
            $user->assign($role);
        }

        return redirect()->route('user.index')->withSuccess('User updated successfully.');
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return redirect()->route('user.index')->with('error', 'You cannot delete your own account.');
        }

        $hasCountries    = $user->createdCountries()->exists();
        $hasBanks        = $user->createdBanks()->exists();
        $hasBankSettings = $user->createdBankSettings()->exists();
        $hasPurposes     = $user->createdPurposes()->exists();
        $hasTransactions = $user->createdTransactions()->exists();

        if ($hasCountries || $hasBanks || $hasBankSettings || $hasPurposes || $hasTransactions) {
            return redirect()->route('user.index')
                ->with('error', 'Cannot delete this user account because they have linked system records (countries, banks, transactions, etc.).');
        }

        $user->delete();

        return redirect()->route('user.index')->withSuccess('User deleted successfully.');
    }

    /**
     * Companies this staff may view: their main company plus the extra ones ticked on the form.
     */
    private function syncViewCountries(User $user, array $validated): void
    {
        $ids = collect($validated['view_country_ids'] ?? [])
            ->push($validated['country_id'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $user->countries()->sync($ids);
    }
}
