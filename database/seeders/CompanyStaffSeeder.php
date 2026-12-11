<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\User;
use Bouncer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class CompanyStaffSeeder extends Seeder
{
    public function run()
    {
        // Same as UserController@store: users.role_id + Bouncer role assignment
        $role = Bouncer::role()->where('name', 'company_staff')->first();
        $country = Country::first();

        if (!$role || !$country) {
            $this->command->error('Run the main seeder first (php artisan db:seed).');
            return;
        }

        $staffs = ['Bryan', 'Marcus', 'Pinky', 'Reeve', 'Roy88', 'Scarlet', 'Steven', 'way', 'yuki'];

        foreach ($staffs as $username) {
            $user = User::firstOrCreate(
                ['username' => $username],
                [
                    'name'       => $username,
                    'email'      => null,
                    'password'   => Hash::make('123456'),
                    'role_id'    => $role->id,
                    'country_id' => $country->id,
                    'is_active'  => 1,
                    'is_banned'  => 0,
                ]
            );

            if (!$user->isA('company_staff')) {
                $user->assign($role);
            }
        }

        $this->command->info(count($staffs) . ' company staff ready (password: 123456).');
    }
}
