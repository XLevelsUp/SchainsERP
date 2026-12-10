<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * How pay is worked out (agreed 2026-12-10, as the legacy software does):
 *
 *  - Per-day salary = monthly basic / 30.5, rounded to whole rupees (half
 *    up). E.g. 17,000 -> 557, 30,000 -> 984. Salary is whole rupees
 *    (2026-12-08).
 *  - Every calendar day of a pay period is paid except leave days, and a
 *    Sunday is always paid even when the person is absent, so leave can
 *    only fall on the period's non-Sundays.
 *  - Working days = calendar days - leave days; total = working days x the
 *    per-day salary.
 *
 * The console's Salary Details form shows the same figures as it's filled
 * in (frontend/src/lib/salary.ts); the server always recomputes them.
 */
final class SalaryRules
{
    /** The divisor turning a monthly basic into a day's pay. */
    public const DAYS_PER_MONTH = '30.5';

    /** The longest pay period accepted, in calendar days. */
    public const MAX_PERIOD_DAYS = 366;

    /** basic / 30.5, rounded half up to whole rupees: floor((4b + 61) / 122). */
    public static function perDayFromBasic(int $monthlyBasic): int
    {
        if ($monthlyBasic <= 0) {
            return 0;
        }

        return (int) bcdiv(bcadd(bcmul((string) $monthlyBasic, '4'), '61'), '122', 0);
    }

    /** Calendar days in the period, both ends included. */
    public static function calendarDays(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) CarbonImmutable::parse($from->toDateString())
            ->diffInDays(CarbonImmutable::parse($to->toDateString())) + 1;
    }

    /** The period's days that can be leave: every day but Sundays. */
    public static function leaveableDays(CarbonInterface $from, CarbonInterface $to): int
    {
        $days = self::calendarDays($from, $to);
        $sundays = intdiv($days, 7);
        // The days left over after whole weeks: is a Sunday among them?
        $start = CarbonImmutable::parse($from->toDateString());
        for ($i = 0; $i < $days % 7; $i++) {
            if ($start->addDays($i)->isSunday()) {
                $sundays++;
            }
        }

        return $days - $sundays;
    }

    public static function workingDays(CarbonInterface $from, CarbonInterface $to, int $leaveDays): int
    {
        return self::calendarDays($from, $to) - $leaveDays;
    }

    /** working days x per-day salary, as a 2-decimal string. */
    public static function total(int $workingDays, int $perDaySalary): string
    {
        return bcmul((string) $workingDays, (string) $perDaySalary, 2);
    }
}
