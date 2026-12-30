<?php

namespace App\Services;

use App\Support\CompanyDb;
use Illuminate\Support\Carbon;

/**
 * The Wastage Report and the Gold Wastage Report (agreed 2026-12-03), in
 * both logins (heads only in the app): the stock entries that carry
 * wastage over a date range, OUT and IN, as the legacy screens list them.
 * Read-only.
 *
 * Which entries:
 *  - OUT: stock_details rows with stock_type OUT. IN: stock_in_details rows
 *    (Stock In, GMS In, Numeric Wastage In) plus stock_details rows with
 *    stock_type IN. Only stock_details ids open in ID Wise (`source`).
 *  - Wastage Report ('fitem'): entries of the FITEM items (items marked
 *    is_need_fitem_shown). Wastage = Grams x (Touch - MTouch) / 100 when the
 *    entry has an MTouch (the legacy rule, 273.04 x (94.5 - 91.7) = 7.645),
 *    otherwise the stored wastage grams (waste_value). Wastage Purity =
 *    Wastage, as on the legacy screen.
 *  - Gold Wastage Report ('gold'): entries of the other items. Wastage = the
 *    stored wastage grams; Wastage Purity = what the entry added to purity
 *    beyond Grams x Touch / 100 (agreed: "as our purity holds it"; Stock In /
 *    Out add the wastage grams, so it is waste_value there).
 *  - Numeric Wastage entries store their amount per piece in mtouch, so
 *    they have no MTouch here.
 *  - Only entries whose wastage or wastage purity isn't 0. Reversals of a
 *    corrected entry are listed too (negative), so the pair nets to 0.
 *
 * Totals per table; TOTAL = OUT - IN, as on the legacy screens (the Gold
 * screen's TOTAL grams -6.464 = 0 - 6.464). Each figure is rounded to 3
 * decimals before it is summed. The legacy screens' second "Total" line,
 * which counts wastage purity twice, is left out (agreed).
 *
 * Closing Stock's Daily Wastage / Daily Gold Wastage are this report's
 * TOTAL wastage purity for the day (grams = TOTAL grams); the gold line for
 * the GOLD item, the Gold Wastage page's default (see dailyLine()).
 */
class WastageReportService
{
    public const KINDS = ['fitem', 'gold'];

    private const SCALE = 8;

    /**
     * @param 'fitem'|'gold' $kind
     */
    public function report(string $kind, ?int $itemId, string $fromDate, string $toDate): array
    {
        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->startOfDay()->addDay();

        $itemIds = $this->itemIds($kind, $itemId);
        $rows = $itemIds === [] ? collect() : $this->rows($kind, $itemIds, $from, $to);

        $out = $this->section($rows->where('side', 'out')->values()->all());
        $in = $this->section($rows->where('side', 'in')->values()->all());

        $total = [];
        foreach (['grams', 'purity', 'wastage', 'wastage_purity'] as $key) {
            $total[$key] = $this->round(bcsub($out[$key], $in[$key], self::SCALE), 3);
        }

        return [
            'kind' => $kind,
            'item_id' => $itemId,
            'from_date' => $from->toDateString(),
            'to_date' => $to->copy()->subDay()->toDateString(),
            'out' => $out,
            'in' => $in,
            'total' => $total,
        ];
    }

    /** Closing Stock's wastage line for a day: the report's TOTAL wastage purity and grams. */
    public function dailyLine(string $kind, string $date): array
    {
        $itemId = null;
        if ($kind === 'gold') {
            $itemId = $this->goldItemId();
            if ($itemId === null) {
                return ['purity' => '0.000', 'grams' => '0.000', 'pending' => false];
            }
        }
        $report = $this->report($kind, $itemId, $date, $date);

        return ['purity' => $report['total']['wastage_purity'], 'grams' => $report['total']['grams'], 'pending' => false];
    }

    /** The GOLD item (by name), the Gold Wastage page's default item. */
    public function goldItemId(): ?int
    {
        $id = CompanyDb::table('items')->whereRaw('upper(item_name) = ?', ['GOLD'])->orderBy('item_id')->value('item_id');

        return $id === null ? null : (int) $id;
    }

    /** True when the item belongs to this report (FITEM items to 'fitem', the rest to 'gold'). */
    public function itemBelongs(string $kind, int $itemId): bool
    {
        $fitem = (bool) CompanyDb::table('items')->where('item_id', $itemId)->value('is_need_fitem_shown');

        return $kind === 'fitem' ? $fitem : ! $fitem;
    }

    /** @return int[] */
    private function itemIds(string $kind, ?int $itemId): array
    {
        if ($itemId !== null) {
            return $this->itemBelongs($kind, $itemId) ? [$itemId] : [];
        }

        return CompanyDb::table('items')
            ->where('is_need_fitem_shown', $kind === 'fitem')
            ->pluck('item_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Every entry of the FITEM items over the date range, with or without
     * wastage, for the Customer FITEM page (2026-12-10). Same rows and rule
     * as this report's 'fitem' kind, so its OUT / IN totals agree with it;
     * each row keeps the party ids (_given_by / _given_to). Newest first.
     *
     * @param int[] $pickedIds FITEM items; empty = all of them
     * @return \Illuminate\Support\Collection<int, array>
     */
    public function fitemEntries(array $pickedIds, string $fromDate, string $toDate)
    {
        $from = Carbon::parse($fromDate)->startOfDay();
        $to = Carbon::parse($toDate)->startOfDay()->addDay();
        $itemIds = $this->itemIds('fitem', null);
        if ($pickedIds !== []) {
            $itemIds = array_values(array_intersect(array_map('intval', $itemIds), array_map('intval', $pickedIds)));
        }

        return $itemIds === [] ? collect() : $this->rows('fitem', $itemIds, $from, $to, false);
    }

    /** The FITEM items (Orders No order), for the Customer FITEM page's Items filter. */
    public function fitemItems(): array
    {
        return CompanyDb::table('items')->where('is_need_fitem_shown', true)
            ->orderBy('order_no')->orderBy('item_name')
            ->get(['item_id', 'item_name'])
            ->map(fn ($i) => ['item_id' => (int) $i->item_id, 'item_name' => (string) $i->item_name])
            ->all();
    }

    private function rows(string $kind, array $itemIds, Carbon $from, Carbon $to, bool $withWastageOnly = true)
    {
        $columns = ['item_id', 'type', 'given_by', 'given_to', 'grams', 'touch', 'purity', 'waste_value', 'mtouch', 'remarks', 'added_at'];

        $stock = CompanyDb::table('stock_details')
            ->whereIn('item_id', $itemIds)
            ->where('added_at', '>=', $from)->where('added_at', '<', $to)
            ->get(['stock_id as id', 'stock_type', ...$columns])
            ->map(fn ($r) => $this->row($kind, $r, 'stock', strtoupper((string) $r->stock_type) === 'IN' ? 'in' : 'out'));

        $stockIn = CompanyDb::table('stock_in_details')
            ->whereIn('item_id', $itemIds)
            ->where('added_at', '>=', $from)->where('added_at', '<', $to)
            ->get(['stock_in_detail_id as id', ...$columns])
            ->map(fn ($r) => $this->row($kind, $r, 'stock_in', 'in'));

        $rows = $stock->concat($stockIn)->filter(fn (array $row) => ! $withWastageOnly || $row['_keep']);

        $userIds = $rows->pluck('_given_by')->concat($rows->pluck('_given_to'))->filter()->unique()->values()->all();
        $names = $userIds === [] ? collect() : CompanyDb::table('user_details')->whereIn('user_id', $userIds)
            ->get(['user_id', 'name', 'user_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->user_id => (string) ($u->name ?: $u->user_name)]);
        $items = CompanyDb::table('items')->whereIn('item_id', $itemIds)->pluck('item_name', 'item_id');

        return $rows
            ->map(function (array $row) use ($names, $items) {
                $row['item_name'] = (string) ($items[$row['item_id']] ?? '-');
                $row['given_by'] = $names[$row['_given_by']] ?? '-';
                $row['given_to'] = $names[$row['_given_to']] ?? '-';

                return $row;
            })
            // Newest first, as the legacy screens list them.
            ->sort(fn (array $a, array $b) => strcmp((string) $b['added_at'], (string) $a['added_at']) ?: $b['id'] <=> $a['id'])
            ->values();
    }

    private function row(string $kind, object $r, string $source, string $side): array
    {
        $grams = $this->decimal($r->grams);
        $touch = $this->decimal($r->touch);
        $purity = $this->decimal($r->purity);
        // Numeric Wastage entries keep their amount per piece in mtouch: not an MTouch.
        $mtouch = $r->mtouch === null || strtoupper((string) $r->type) === 'NUMERICWASTE' ? null : $this->decimal($r->mtouch);
        $hasMtouch = $mtouch !== null && bccomp($mtouch, '0', self::SCALE) !== 0;

        if ($kind === 'fitem') {
            $wastage = $hasMtouch
                ? bcdiv(bcmul($grams, bcsub($touch, $mtouch, self::SCALE), self::SCALE), '100', self::SCALE)
                : $this->decimal($r->waste_value);
            $wastagePurity = $wastage;
        } else {
            $wastage = $this->decimal($r->waste_value);
            $wastagePurity = bcsub($purity, bcdiv(bcmul($grams, $touch, self::SCALE), '100', self::SCALE), self::SCALE);
        }

        $wastage = $this->round($wastage, 3);
        $wastagePurity = $this->round($wastagePurity, 3);

        return [
            'side' => $side,
            'source' => $source,
            'id' => (int) $r->id,
            'item_id' => (int) $r->item_id,
            'grams' => $this->round($grams, 3),
            'touch' => $this->round($touch, 3),
            'mtouch' => $hasMtouch ? $this->round($mtouch, 3) : null,
            'purity' => $this->round($purity, 3),
            'wastage' => $wastage,
            'wastage_purity' => $wastagePurity,
            'remarks' => $r->remarks,
            'added_at' => $r->added_at === null ? null : Carbon::parse($r->added_at)->format('Y-m-d H:i:s'),
            '_given_by' => $r->given_by === null ? null : (int) $r->given_by,
            '_given_to' => $r->given_to === null ? null : (int) $r->given_to,
            '_keep' => bccomp($wastage, '0', 3) !== 0 || bccomp($wastagePurity, '0', 3) !== 0,
        ];
    }

    private function section(array $rows): array
    {
        $sums = ['grams' => '0', 'purity' => '0', 'wastage' => '0', 'wastage_purity' => '0'];
        foreach ($rows as $row) {
            foreach ($sums as $key => $sum) {
                $sums[$key] = bcadd($sum, $row[$key], self::SCALE);
            }
        }

        return [
            'rows' => array_map(function (array $row) {
                unset($row['side'], $row['_given_by'], $row['_given_to'], $row['_keep']);

                return $row;
            }, $rows),
            'count' => count($rows),
            ...array_map(fn ($sum) => $this->round($sum, 3), $sums),
        ];
    }

    /** A stored number as an exact decimal string. */
    private function decimal($value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }
        $text = is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) ? $value : sprintf('%.' . self::SCALE . 'F', (float) $value);

        return bcadd($text, '0', self::SCALE);
    }

    /** Half away from zero. */
    private function round(string $value, int $places): string
    {
        $offset = '0.' . str_repeat('0', $places) . '5';
        $negative = bccomp($value, '0', self::SCALE) < 0;
        $rounded = $negative ? bcsub($value, $offset, $places) : bcadd($value, $offset, $places);
        if ($negative && bccomp($rounded, '0', $places) === 0) {
            return number_format(0, $places, '.', '');
        }

        return $rounded;
    }
}
