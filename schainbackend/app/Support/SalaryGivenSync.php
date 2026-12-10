<?php

namespace App\Support;

use App\Models\CashTxnDetail;
use App\Models\SalaryGiven;
use App\Models\UserDetail;

/**
 * Cash Out to a salary person -> Salary Given Details (agreed 2026-12-10,
 * the legacy CashTxnDetailsController::actionCreate behaviour).
 *
 * A plain Cash Out (type EXPENSE: Cash Management's Pay, the Stocks page's
 * Cash Out) to a user marked as a salary person writes one Salary Given row,
 * linked to the cash entry, in the same database transaction. Editing that
 * cash entry keeps the row in step (amount, date, remarks). Cash entries
 * can't be deleted (agreed 2026-11-12), so neither can these rows.
 *
 * Nothing here moves a balance: the cash entry already did.
 */
final class SalaryGivenSync
{
    /** Called right after a Cash Out is created, inside its transaction. */
    public static function recordCashPayment(CashTxnDetail $txn, UserDetail $recipient): ?SalaryGiven
    {
        if ($txn->type !== 'EXPENSE' || !$recipient->is_salary_person) {
            return null;
        }

        return SalaryGiven::create([
            'employee_id' => $recipient->user_id,
            'given_date' => ($txn->created_at ?? now())->toDateString(),
            'amount' => $txn->amount,
            'remarks' => self::remarks($txn->remarks),
            'source' => SalaryGiven::SOURCE_CASH,
            'cash_txn_id' => $txn->txn_id,
            'added_by_user_id' => $txn->added_by,
        ]);
    }

    /** Called after a cash entry is edited, inside the edit's transaction. */
    public static function cashEntryEdited(CashTxnDetail $txn): void
    {
        SalaryGiven::where('cash_txn_id', $txn->txn_id)->update([
            'given_date' => ($txn->created_at ?? now())->toDateString(),
            'amount' => $txn->amount,
            'remarks' => self::remarks($txn->remarks),
            'updated_at' => now(),
        ]);
    }

    private static function remarks(?string $remarks): ?string
    {
        $remarks = trim((string) $remarks);

        return $remarks === '' ? null : mb_substr($remarks, 0, 500);
    }
}
