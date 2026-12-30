<?php

namespace Database\Seeders;

use App\Support\CompanyDb;
use Database\Seeders\Support\CompanySeeder;
use Illuminate\Support\Facades\DB;
use App\Models\BankDetail;

class BankDetailSeeder extends CompanySeeder
{
    public function run(): void
    {
        $banks = [
            ['account_name' => 'State Bank of India - Main', 'ledger_balance' => 0, 'is_active' => true],
            ['account_name' => 'HDFC Bank - City Branch',    'ledger_balance' => 0, 'is_active' => true],
        ];

        foreach ($banks as $bank) {
            $exists = CompanyDb::table('bank_details')->where('account_name', $bank['account_name'])->exists();
            if (!$exists) {
                BankDetail::create($bank);
            }
        }
    }
}
