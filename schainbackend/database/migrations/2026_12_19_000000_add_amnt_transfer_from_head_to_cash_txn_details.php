<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The Pay modal's "Amount Transfer From Head" switch (agreed 2026-12-19),
| named as in the legacy cash_txn table. true (every entry so far): the
| amount moved the parties' balances. false: the entry only records the
| amount; no balance, bank or snapshot moved (CashTxnDetailService).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_txn_details', function (Blueprint $table) {
            $table->boolean('amnt_transfer_from_head')->default(true)->after('is_hide');
        });
    }

    public function down(): void
    {
        Schema::table('cash_txn_details', function (Blueprint $table) {
            $table->dropColumn('amnt_transfer_from_head');
        });
    }
};
