<?php

namespace App\Traits;

use App\Models\Country;
use Illuminate\Support\Facades\Auth;

trait CountryScopeTrait
{
    /**
     * Company ids the current page should show, or null for "everything".
     *
     * - Super Admin: the company picked in the switcher, "See All" = everything.
     * - Staff: only companies they are allowed to see (main country + extra ones).
     *   A staff with several companies can switch between them, or pick "All my companies".
     */
    protected function activeCountryIds(): ?array
    {
        $user = Auth::user();

        if (!$user) {
            return null;
        }

        $active = session('active_country_id');

        if ($user->isSuperAdmin()) {
            if ($active === 'no') {
                return null;
            }

            $countryId = $active ?: $user->country_id;

            return $countryId ? [(int) $countryId] : null;
        }

        $allowed = $user->allowedCountryIds();

        if ($active === 'no') {
            return $allowed;
        }

        if ($active && in_array((int) $active, $allowed, true)) {
            return [(int) $active];
        }

        return [(int) $user->country_id];
    }

    protected function scopeByCountry($query, $column = 'country_id')
    {
        $ids = $this->activeCountryIds();

        if ($ids !== null) {
            $query->whereIn($column, $ids);
        }

        return $query;
    }

    /**
     * Stop a user opening a record (e.g. a bank account's log) of a company they may not see.
     */
    protected function ensureCanViewCountry($countryId)
    {
        $user = Auth::user();

        if ($user && !$user->canViewCountry($countryId)) {
            abort(403, 'You do not have access to this company.');
        }
    }

    public function getScopedCountriesForForm(&$disableCountry)
    {
        $activeCountryId = session('active_country_id');
        $disableCountry = false;

        if ($activeCountryId !== 'no' && !empty($activeCountryId)) {
            $ids = $this->activeCountryIds() ?? [(int) $activeCountryId];
            $countries = Country::whereIn('id', $ids)->get();
            $disableCountry = $countries->count() === 1;
        } else {
            $query = Country::where('is_active', 1);
            $this->scopeByCountry($query, 'id');
            $countries = $query->get();
        }

        return $countries;
    }
}
