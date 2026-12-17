<?php

namespace App\Support;

use App\Models\CashTxnDetail;
use App\Models\SalaryDetail;
use App\Models\UserDetail;
use App\Services\SystemLogService;
use Illuminate\Support\Facades\Cache;

/**
 * A saved salary period -> Cash Management (agreed 2026-12-17).
 *
 * Saving a period on Salary Details (console) writes one cash entry, in the
 * same database transaction:
 *
 *   type SALARY, Given By = the salary person, Given To = the head picked on
 *   the form (it stands for the company), amount = the period's total, cash
 *   on hand, dated when it's saved.
 *
 * It shows in that head's In history on Cash Management. Only the salary
 * person's cash balance moves (agreed): it goes DOWN by the total, so a
 * negative balance is what the company still owes them. The head's cash
 * moves only when the salary is really paid: a Cash Out to the person, which
 * also lands in Salary Given Details (SalaryGivenSync).
 *
 * The entry is never edited from Cash Management (CashTxnEditService edits
 * Cash In, Cash Out and Auto Entry only), and a period with one can't be
 * deleted (agreed), so the two always agree. No money moves when a salary is
 * saved, so One Day Action and the Dashboard leave SALARY out
 * (ReportService::oneDayCashQuery).
 *
 * added_by: the entry is made from the admin console, and an admin isn't a
 * user, so it is CONSOLE_ADDED_BY (0). Who saved it is on the period
 * (added_by_admin_id) and in the system log (admin_id).
 */
final class SalaryCashLink
{
    public const TYPE = 'SALARY';

    public const CONSOLE_ADDED_BY = 0;

    /**
     * Called by the period's save, inside its transaction, with the salary
     * person and the head already locked (lockForUpdate).
     */
    public static function recordGenerated(SalaryDetail $detail, UserDetail $employee, UserDetail $head, ?string $salaryType): CashTxnDetail
    {
        $amount = self::decimal($detail->total_salary);

        $employeeOpeningCash = self::decimal($employee->rak_cash_balance);
        $employeeRtgs = self::decimal($employee->rak_rtgs_balance);
        $headCash = self::decimal($head->rak_cash_balance);
        $headRtgs = self::decimal($head->rak_rtgs_balance);

        // Only the person's side: the company now owes them the total.
        $employeeClosingCash = bcsub($employeeOpeningCash, $amount, 4);
        $employee->rak_cash_balance = $employeeClosingCash;
        $employee->save();

        $txn = CashTxnDetail::create([
            'type' => self::TYPE,
            'sender_id' => $employee->user_id,
            'recipient_id' => $head->user_id,
            'category_id' => null,
            'amount' => $amount,
            'sender_opening_cash' => $employeeOpeningCash,
            'sender_opening_rtgs' => $employeeRtgs,
            'recipient_opening_cash' => $headCash,
            'recipient_opening_rtgs' => $headRtgs,
            'sender_closing_cash' => $employeeClosingCash,
            'sender_closing_rtgs' => $employeeRtgs,
            'recipient_closing_cash' => $headCash,
            'recipient_closing_rtgs' => $headRtgs,
            'payment_method' => 'CASH_ON_HAND',
            'bank_account_id' => null,
            'remarks' => self::remarks($detail, $salaryType),
            'added_by' => self::CONSOLE_ADDED_BY,
        ]);

        $detail->cash_txn_id = $txn->txn_id;
        $detail->save();

        Cache::forget("user:{$employee->user_id}:balances");

        SystemLogService::log(
            'CASH',
            'SALARY_GENERATED',
            null,
            $txn->txn_id,
            'cash_txn_details',
            "Salary of {$amount} for User #{$employee->user_id} to User #{$head->user_id} (salary period #{$detail->salary_id})",
            null,
            [
                'amount' => $amount,
                'salary_id' => $detail->salary_id,
                'sender_id' => $employee->user_id,
                'recipient_id' => $head->user_id,
            ],
        );

        return $txn;
    }

    /**
     * Cash Management's green box for one user: their latest saved salary
     * period (the latest To Date, then From Date; every salary type saved for
     * those same dates is added together) and their cash balance. The
     * balance is null for a viewer who may not see it (BalanceVisibility).
     */
    public static function summary(UserDetail $user): array
    {
        $latest = SalaryDetail::where('employee_id', $user->user_id)
            ->orderByDesc('to_date')
            ->orderByDesc('from_date')
            ->first(['from_date', 'to_date']);

        $period = null;
        if ($latest) {
            $rows = SalaryDetail::with('component:component_id,component_name')
                ->where('employee_id', $user->user_id)
                ->whereDate('from_date', $latest->from_date->toDateString())
                ->whereDate('to_date', $latest->to_date->toDateString())
                ->orderBy('salary_id')
                ->get();

            $total = '0';
            foreach ($rows as $row) {
                $total = bcadd($total, self::decimal($row->total_salary), 4);
            }

            $period = [
                'from_date' => $latest->from_date->toDateString(),
                'to_date' => $latest->to_date->toDateString(),
                'total_salary' => bcadd($total, '0', 2),
                'salary_types' => $rows->map(fn ($row) => $row->component?->component_name)
                    ->filter()->unique()->values()->all(),
            ];
        }

        return [
            'user_id' => $user->user_id,
            'name' => $user->name ?: $user->user_name,
            'is_salary_person' => (bool) $user->is_salary_person,
            'cash_balance' => BalanceVisibility::canSeeBalancesOf($user->user_id)
                ? bcadd(self::decimal($user->rak_cash_balance), '0', 2)
                : null,
            'period' => $period,
        ];
    }

    /** "BASIC SALARY 01-Dec-2026 to 17-Dec-2026 (16 × 11,746)". */
    private static function remarks(SalaryDetail $detail, ?string $salaryType): string
    {
        return sprintf(
            '%s %s to %s (%d × %s)',
            $salaryType ?: 'SALARY',
            $detail->from_date->format('d-M-Y'),
            $detail->to_date->format('d-M-Y'),
            (int) $detail->working_days,
            number_format((int) $detail->per_day_salary),
        );
    }

    /**
     * A plain decimal string bcmath accepts. Decimal strings (the stored
     * total) are kept exactly; the float-cast balances go through sprintf,
     * since a float can print as 1.0E-5.
     */
    private static function decimal(mixed $value): string
    {
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            return $value;
        }

        return sprintf('%.4F', (float) ($value ?? 0));
    }
}
