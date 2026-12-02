<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The Completed History Report (2026-12-02), in the company group of both
 * logins: the complete_history rows, newest first, with the legacy screen's
 * filters (User, From Date, To Date; each optional, inclusive) and the
 * totals of Closing Grams, Closing Purity and Amount over the search.
 *
 * Every matching row is returned (no paging): a user is completed a few
 * times a month, and each load needs the special password, so Load More
 * would ask for it again and again. Read-only.
 */
class CompleteHistoryReportService
{
    private const SCALE = 6;

    public function report(array $filters): array
    {
        $query = DB::table('complete_history as ch')
            ->leftJoin('user_details as u', 'u.user_id', '=', 'ch.user_id')
            ->leftJoin('user_details as adder', 'adder.user_id', '=', 'ch.added_by');

        if (!empty($filters['user_id'])) {
            $query->where('ch.user_id', (int) $filters['user_id']);
        }
        if (!empty($filters['from_date'])) {
            $query->where('ch.added_at', '>=', Carbon::parse($filters['from_date'])->startOfDay());
        }
        if (!empty($filters['to_date'])) {
            $query->where('ch.added_at', '<', Carbon::parse($filters['to_date'])->addDay()->startOfDay());
        }

        $rows = $query->orderByDesc('ch.complete_id')->get([
            'ch.complete_id', 'ch.user_id', 'ch.from_stock_id', 'ch.to_stock_id',
            'ch.closing_grams', 'ch.closing_purity', 'ch.rate', 'ch.hallmark', 'ch.amount',
            'ch.added_by', 'ch.added_at',
            'u.name as user_name', 'u.user_name as user_login',
            'adder.name as added_by_name', 'adder.user_name as added_by_login',
        ]);

        $grams = '0';
        $purity = '0';
        $amount = '0';
        $records = $rows->map(function ($row) use (&$grams, &$purity, &$amount) {
            $g = $this->decimal($row->closing_grams);
            $p = $this->decimal($row->closing_purity);
            $a = $this->decimal($row->amount);
            $grams = bcadd($grams, $g, self::SCALE);
            $purity = bcadd($purity, $p, self::SCALE);
            $amount = bcadd($amount, $a, self::SCALE);

            return [
                'complete_id' => (int) $row->complete_id,
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user_name ?: $row->user_login,
                'from_stock_id' => $row->from_stock_id === null ? null : (int) $row->from_stock_id,
                'to_stock_id' => $row->to_stock_id === null ? null : (int) $row->to_stock_id,
                'closing_grams' => $this->round($g, 3),
                'closing_purity' => $this->round($p, 3),
                'rate' => $this->round($this->decimal($row->rate), 2),
                'hallmark' => $this->round($this->decimal($row->hallmark), 3),
                'amount' => $this->round($a, 3),
                'added_by' => $row->added_by === null ? null : (int) $row->added_by,
                'added_by_name' => $row->added_by_name ?: $row->added_by_login,
                'added_at' => $row->added_at,
            ];
        })->values()->all();

        return [
            'records' => $records,
            'count' => count($records),
            'totals' => [
                'grams' => $this->round($grams, 3),
                'purity' => $this->round($purity, 3),
                'amount' => $this->round($amount, 3),
            ],
        ];
    }

    /** A stored number as an exact decimal string. */
    private function decimal($value): string
    {
        return sprintf('%.' . self::SCALE . 'F', (float) ($value ?? 0));
    }

    /** Half away from zero. */
    private function round(string $value, int $places): string
    {
        $offset = '0.' . str_repeat('0', $places) . '5';
        $negative = bccomp($value, '0', self::SCALE) < 0;
        $rounded = $negative ? bcsub($value, $offset, $places) : bcadd($value, $offset, $places);
        if ($negative && !str_starts_with($rounded, '-')) {
            $rounded = '-' . $rounded;
        }

        return $rounded;
    }
}
