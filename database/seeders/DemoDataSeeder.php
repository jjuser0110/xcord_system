<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\BankPhoneNumber;
use App\Models\BankSetting;
use App\Models\BankSnapshot;
use App\Models\Country;
use App\Models\MerchantSettlement;
use App\Models\ProviderSettlement;
use App\Models\Purpose;
use App\Models\Transaction;
use App\Models\User;
use App\Traits\HasMonthlySummary;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for exploring the system on a local database.
 *
 * Fills in: Malaysia (MYR), banks, purposes, bank accounts (with phone numbers),
 * ~45 days of transactions (customer in/out, internal transfers, provider and
 * merchant settlements), monthly summaries and daily snapshots.
 *
 * Records are created the same way the controllers create them
 * (BankSettingController@store, TransactionController@store).
 *
 * Safe to re-run: master data uses firstOrCreate, and the transaction part
 * is skipped when demo transactions (transaction_no containing "-DEMO-") exist.
 *
 * Run after the main seeder:
 *   php artisan db:seed
 *   php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    use HasMonthlySummary;

    private const DAYS = 45;

    public function run()
    {
        $admin = User::where('username', 'superadmin')->first();
        if (!$admin) {
            $this->command->error('Run the main seeder first (php artisan db:seed).');
            return;
        }

        // Opening Balance / Manual Adjust purposes (idempotent)
        $this->call(PurposeSeeder::class);

        // Company staff, if that seeder is in this repo
        if (class_exists(CompanyStaffSeeder::class)) {
            $this->call(CompanyStaffSeeder::class);
        }

        mt_srand(20261211); // same data every fresh run

        $country = Country::firstOrCreate(
            ['currency_code' => 'MYR'],
            ['name' => 'Malaysia', 'is_active' => 1, 'created_by_id' => $admin->id]
        );

        $banks    = $this->seedBanks($country, $admin);
        $purposes = $this->seedPurposes($country, $admin);

        if (Transaction::where('transaction_no', 'like', '%-DEMO-%')->exists()) {
            $this->command->warn('Demo transactions already exist, skipping accounts and transactions.');
            return;
        }

        DB::transaction(function () use ($country, $banks, $purposes, $admin) {
            $users    = $this->creators($country, $admin);
            $accounts = $this->seedAccounts($country, $banks, $admin);
            $this->seedTransactions($accounts, $purposes, $users);
        });

        $this->command->info('Demo data ready.');
    }

    // ------------------------------------------------------------------
    // Master data
    // ------------------------------------------------------------------

    private function seedBanks(Country $country, User $admin): array
    {
        $list = [
            'MBB'  => 'Maybank',
            'CIMB' => 'CIMB Bank',
            'PBB'  => 'Public Bank',
            'HLB'  => 'Hong Leong Bank',
            'RHB'  => 'RHB Bank',
            'TNG'  => 'TNG',
        ];

        $banks = [];
        foreach ($list as $short => $name) {
            $banks[$short] = Bank::firstOrCreate(
                ['short_name' => $short],
                [
                    'bank_name'     => $name,
                    'country_id'    => $country->id,
                    'created_by_id' => $admin->id,
                    'is_active'     => 1,
                ]
            );
        }

        return $banks;
    }

    private function seedPurposes(Country $country, User $admin): array
    {
        $defs = [
            'deposit' => [
                'title' => 'Customer Deposit', 'money_flow_type' => 'bank_in',
                'description' => 'Customer deposit',
            ],
            'withdraw' => [
                'title' => 'Customer Withdrawal', 'money_flow_type' => 'bank_out',
                'description' => 'Customer withdrawal',
            ],
            'internal' => [
                'title' => 'Internal Transfer', 'money_flow_type' => 'both',
                'description' => 'Move money between own accounts',
            ],
            'topup' => [
                'title' => 'Topup to Provider', 'money_flow_type' => 'bank_out',
                'description' => 'Topup credit to provider',
                'has_provider_settlement' => 1, 'provider_name' => 'Provider A',
                'show_on_topup_to_provider' => 1,
            ],
            'received' => [
                'title' => 'Received from Provider', 'money_flow_type' => 'bank_in',
                'description' => 'Settlement received from provider',
                'has_provider_settlement' => 1, 'provider_name' => 'Provider A',
                'show_on_received_from_provider' => 1,
            ],
            'merchant' => [
                'title' => 'Transfer for Merchant', 'money_flow_type' => 'bank_out',
                'description' => 'Payout to merchant',
                'show_on_transfer_for_merchant' => 1,
            ],
            'charges' => [
                'title' => 'Bank Charges', 'money_flow_type' => 'bank_out',
                'description' => 'Bank fees and charges',
            ],
        ];

        $purposes = [];
        foreach ($defs as $key => $def) {
            $purpose = Purpose::firstOrCreate(
                ['title' => $def['title']],
                array_merge([
                    'is_global'     => 0,
                    'is_active'     => 1,
                    'created_by_id' => $admin->id,
                ], $def)
            );
            $purpose->countries()->syncWithoutDetaching([$country->id]);
            $purposes[$key] = $purpose;
        }

        $purposes['opening'] = Purpose::where('title', 'Opening Balance')->first();

        return $purposes;
    }

    private function creators(Country $country, User $admin): array
    {
        $staff = User::where('country_id', $country->id)
            ->where('id', '!=', $admin->id)
            ->where('is_active', 1)
            ->whereHas('roles', fn ($q) => $q->where('name', 'company_staff'))
            ->pluck('id')
            ->all();

        return array_merge([$admin->id], $staff);
    }

    private function seedAccounts(Country $country, array $banks, User $admin): array
    {
        $defs = [
            ['MBB',  'Tan Ah Kow',     50000, 'white',   [['DIGI', '0123456701']]],
            ['CIMB', 'Lee Mei Ling',   30000, '#fff3cd', [['HOTLINK', '0173456702']]],
            ['PBB',  'Ahmad bin Ali',  20000, '#d1e7dd', [['UMOBILE', '0183456703']]],
            ['HLB',  'Wong Kah Wai',   15000, '#cfe2ff', []],
            ['RHB',  'Siti Nurhaliza', 10000, 'white',   [['XOX', '0193456705'], ['TUNETALK', '0113456706']]],
            ['TNG',  'Lim Boon Huat',   5000, '#f8d7da', []],
        ];

        $openedAt = Carbon::today()->subDays(self::DAYS)->setTime(9, 0);
        $accounts = [];

        foreach ($defs as [$short, $owner, $capital, $color, $phones]) {
            $setting = BankSetting::create([
                'bank_id'       => $banks[$short]->id,
                'country_id'    => $country->id,
                'owner_name'    => $owner,
                'capital'       => $capital,
                'amount'        => $capital,
                'color'         => $color,
                'created_by_id' => $admin->id,
                'is_active'     => 1,
                'sort_order'    => BankSetting::withTrashed()->max('sort_order') + 1,
            ]);
            $setting->created_at = $openedAt;
            $setting->save();

            foreach ($phones as $i => [$telco, $number]) {
                BankPhoneNumber::create([
                    'bank_setting_id' => $setting->id,
                    'telco'           => $telco,
                    'phone_number'    => $number,
                    // first number expires soon so the expiry warning has data
                    'expired_date'    => Carbon::today()->addDays($i === 0 ? 10 : 200),
                ]);
            }

            $accounts[] = $setting;
        }

        return $accounts;
    }

    // ------------------------------------------------------------------
    // Transactions
    // ------------------------------------------------------------------

    private int $seq = 0;
    private array $balance = [];
    private array $touched = []; // [bank_setting_id][closing_month] = true

    private function seedTransactions(array $accounts, array $purposes, array $users): void
    {
        $start = Carbon::today()->subDays(self::DAYS);

        foreach ($accounts as $acc) {
            $this->balance[$acc->id] = (float) $acc->capital;
        }

        // Opening balance, same as BankSettingController@store
        foreach ($accounts as $acc) {
            $at = $start->copy()->setTime(9, 0);
            $this->tx([
                'transaction_no'     => 'TRX-OP-DEMO-' . $this->next(),
                'country_id'         => $acc->country_id,
                'bank_setting_id'    => $acc->id,
                'type'               => 'adjustment',
                'transfer_direction' => '+',
                'amount'             => $acc->capital,
                'start_balance'      => 0,
                'end_balance'        => $acc->capital,
                'purpose_id'         => $purposes['opening']->id ?? 1,
                'remark_1'           => 'Opening Balance Capital Initialization',
                'created_by_id'      => $users[0],
            ], $at);
        }

        for ($d = 0; $d <= self::DAYS; $d++) {
            $day = $start->copy()->addDays($d);
            $time = $day->copy()->setTime(10, 0);

            // Customer deposits and withdrawals
            $n = mt_rand(2, 5);
            for ($i = 0; $i < $n; $i++) {
                $time->addMinutes(mt_rand(15, 90));
                $acc = $accounts[array_rand($accounts)];
                if (mt_rand(1, 100) <= 55) {
                    $this->customer($acc, '+', $this->amount(100, 5000), $purposes['deposit'], $users, $time, 'Cust ' . mt_rand(1000, 9999));
                } else {
                    $this->customer($acc, '-', $this->amount(100, 3000), $purposes['withdraw'], $users, $time, 'Cust ' . mt_rand(1000, 9999));
                }
            }

            // Internal transfer every 3 days
            if ($d % 3 === 1) {
                $time->addMinutes(30);
                [$a, $b] = $this->twoAccounts($accounts);
                $this->internal($a, $b, $this->amount(1000, 8000), $purposes['internal'], $users, $time);
            }

            // Provider topup / receive and merchant payout once a week
            if ($d % 7 === 2) {
                $time->addMinutes(20);
                $this->customer($accounts[0], '-', $this->amount(2000, 6000), $purposes['topup'], $users, $time, 'Topup Provider A');
            }
            if ($d % 7 === 5) {
                $time->addMinutes(20);
                $this->customer($accounts[1], '+', $this->amount(3000, 9000), $purposes['received'], $users, $time, 'Provider A settlement');
            }
            if ($d % 7 === 4) {
                $time->addMinutes(20);
                $this->customer($accounts[2], '-', $this->amount(500, 4000), $purposes['merchant'], $users, $time, 'Merchant payout');
            }

            // Monthly bank charges on the 1st
            if ($day->day === 1) {
                foreach ($accounts as $acc) {
                    $time->addMinutes(1);
                    $this->customer($acc, '-', 10.00, $purposes['charges'], $users, $time, 'Monthly fee');
                }
            }

            // End-of-day snapshot, like CalculateDailyBanks (skip today: the cron does it)
            if (!$day->isToday()) {
                foreach ($accounts as $acc) {
                    BankSnapshot::updateOrCreate(
                        ['bank_setting_id' => $acc->id, 'snapshot_date' => $day->toDateString()],
                        ['country_id' => $acc->country_id, 'capital' => $this->balance[$acc->id]]
                    );
                }
            }
        }

        // Final balances on the accounts
        foreach ($accounts as $acc) {
            $acc->update(['amount' => $this->balance[$acc->id]]);
        }

        // Monthly summaries, same as the controllers
        foreach ($this->touched as $bankId => $months) {
            $list = array_keys($months);
            sort($list);
            foreach ($list as $month) {
                $this->refreshMonthlySummary($bankId, $month);
            }
        }

        $this->command->info(Transaction::where('transaction_no', 'like', '%-DEMO-%')->count() . ' demo transactions created.');
    }

    /** Same as TransactionController@store, "customer" branch */
    private function customer(BankSetting $acc, string $dir, float $amount, Purpose $purpose, array $users, Carbon $at, ?string $remark): void
    {
        $start = $this->balance[$acc->id];
        if ($dir === '-' && $start < $amount) {
            return; // the app would reject this (insufficient balance)
        }
        $end = $dir === '+' ? $start + $amount : $start - $amount;
        $this->balance[$acc->id] = $end;

        $tx = $this->tx([
            'transaction_no'         => 'TXN-CUST-DEMO-' . $this->next(),
            'country_id'             => $acc->country_id,
            'bank_setting_id'        => $acc->id,
            'type'                   => 'customer',
            'target_bank_setting_id' => null,
            'transfer_direction'     => $dir,
            'amount'                 => $amount,
            'start_balance'          => $start,
            'end_balance'            => $end,
            'target_start_balance'   => 0,
            'target_end_balance'     => 0,
            'purpose_id'             => $purpose->id,
            'remark_1'               => $remark,
            'created_by_id'          => $users[array_rand($users)],
        ], $at);

        $this->settlements($purpose, $tx, $acc, $dir === '+' ? $amount : -$amount);
    }

    /** Same as TransactionController@store, "own" (internal transfer) branch */
    private function internal(BankSetting $src, BankSetting $dst, float $amount, Purpose $purpose, array $users, Carbon $at): void
    {
        $srcStart = $this->balance[$src->id];
        if ($srcStart < $amount) {
            return;
        }
        $dstStart = $this->balance[$dst->id];
        $srcEnd = $srcStart - $amount;
        $dstEnd = $dstStart + $amount;
        $this->balance[$src->id] = $srcEnd;
        $this->balance[$dst->id] = $dstEnd;

        $batch = 'DEMO-' . $this->next();
        $by = $users[array_rand($users)];
        $srcName = $src->owner_name . ' - ' . optional($src->bank)->short_name;
        $dstName = $dst->owner_name . ' - ' . optional($dst->bank)->short_name;

        $this->tx([
            'transaction_no'         => 'TXN-OWN-OUT-' . $batch,
            'country_id'             => $src->country_id,
            'bank_setting_id'        => $src->id,
            'type'                   => 'own',
            'target_bank_setting_id' => $dst->id,
            'transfer_direction'     => '-',
            'amount'                 => $amount,
            'start_balance'          => $srcStart,
            'end_balance'            => $srcEnd,
            'target_start_balance'   => $dstStart,
            'target_end_balance'     => $dstEnd,
            'purpose_id'             => $purpose->id,
            'remark_1'               => 'To ' . $dstName,
            'created_by_id'          => $by,
        ], $at);

        $this->tx([
            'transaction_no'         => 'TXN-OWN-IN-' . $batch,
            'country_id'             => $dst->country_id,
            'bank_setting_id'        => $dst->id,
            'type'                   => 'own',
            'target_bank_setting_id' => $src->id,
            'transfer_direction'     => '+',
            'amount'                 => $amount,
            'start_balance'          => $dstStart,
            'end_balance'            => $dstEnd,
            'target_start_balance'   => $srcStart,
            'target_end_balance'     => $srcEnd,
            'purpose_id'             => $purpose->id,
            'remark_1'               => 'From ' . $srcName,
            'created_by_id'          => $by,
        ], $at);
    }

    /** Same as TransactionController@handleSettlements */
    private function settlements(Purpose $purpose, Transaction $tx, BankSetting $bank, float $amountInFlow): void
    {
        if (($purpose->show_on_received_from_provider || $purpose->show_on_topup_to_provider) && $purpose->has_provider_settlement) {
            $row = ProviderSettlement::create([
                'transaction_id'    => $tx->id,
                'purpose_id'        => $purpose->id,
                'country_id'        => $bank->country_id,
                'bank_setting_id'   => $bank->id,
                'bank_name'         => $bank->bank->bank_name ?? 'Bank',
                'type'              => $purpose->show_on_received_from_provider ? 'in' : 'out',
                'settlement_amount' => $amountInFlow,
                'provider_name'     => $purpose->provider_name,
                'created_by_id'     => $tx->created_by_id,
            ]);
            $this->stamp($row, $tx->created_at);
        }

        if ($purpose->show_on_transfer_for_merchant) {
            $row = MerchantSettlement::create([
                'transaction_id'    => $tx->id,
                'purpose_id'        => $purpose->id,
                'country_id'        => $bank->country_id,
                'bank_setting_id'   => $bank->id,
                'bank_name'         => $bank->bank->bank_name ?? 'Bank',
                'settlement_amount' => $amountInFlow,
                'created_by_id'     => $tx->created_by_id,
            ]);
            $this->stamp($row, $tx->created_at);
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function tx(array $data, Carbon $at): Transaction
    {
        $data['transaction_date'] = $at->toDateString();
        $data['closing_month'] = $at->format('Y-m');
        $data['column_color'] = $data['column_color'] ?? 'white';

        $tx = Transaction::create($data);
        $this->stamp($tx, $at);

        $this->touched[$data['bank_setting_id']][$data['closing_month']] = true;

        return $tx;
    }

    /** Back-date created_at so lists, edits ("today only") and summaries look real */
    private function stamp($model, $at): void
    {
        $model->timestamps = false;
        $model->created_at = $at;
        $model->updated_at = $at;
        $model->save();
    }

    private function next(): string
    {
        return str_pad((string) ++$this->seq, 5, '0', STR_PAD_LEFT);
    }

    private function amount(int $min, int $max): float
    {
        return round(mt_rand($min * 100, $max * 100) / 100, 2);
    }

    private function twoAccounts(array $accounts): array
    {
        $keys = array_rand($accounts, 2);
        if (mt_rand(0, 1)) {
            $keys = array_reverse($keys);
        }
        return [$accounts[$keys[0]], $accounts[$keys[1]]];
    }
}
