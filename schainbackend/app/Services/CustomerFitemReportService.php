<?php

namespace App\Services;

use App\Support\CompanyDb;

/**
 * The company group's Customer FITEM page (agreed 2026-12-10): the legacy
 * "Customer Fitem Report". For each person, what they were given (Out) and
 * gave back (In) of the FITEM items over a date range. Read-only.
 *
 * Who is listed (agreed): the users whose legacy switches are on.
 *  - Out: users with "Customer f-item calculation (out)"
 *    (is_customerfitem_cal_enabled), from the OUT entries they are Given To.
 *  - In: users with "Customer f-item calculation (in)"
 *    (is_customerfitem_cal_in_enabled), from the IN entries they are Given By.
 *  - Only people with entries in the range; deleted and ADMIN-role users are
 *    left out, as on every balance page.
 *
 * Which entries (agreed): every entry of the FITEM items, the Wastage
 * Report's rows (WastageReportService::fitemEntries) with its wastage rule,
 * zero-wastage entries included. Reversals are listed too, so a corrected
 * pair nets out.
 *
 * Whose entries (agreed 2026-12-23): in the app only the signed-in head's
 * own dealings (what the head gave out / received), whether or not a user is
 * picked; the console every head's.
 *
 * The OUT / TOTAL / IN boxes show grams PLUS wastage, as the legacy screen
 * (agreed 2026-12-23: rows 19.17 + wastage 0.25 = 19.42): that is
 * `grams_with_wastage`. `grams` stays the plain sum of the rows.
 *
 * Rows are sorted by Total Grams, high to low (the legacy order). Each
 * figure is rounded to 3 before it is summed; TOTAL = OUT - IN (the legacy
 * screen: 1040.083 - 85.469 = 954.614). `entries` are the rows behind the
 * figures (the Details view and each person's details), newest first.
 */
class CustomerFitemReportService
{
    private const SCALE = 8;

    private const FIGURES = ['grams', 'purity', 'wastage'];

    public function __construct(private WastageReportService $wastage) {}

    /**
     * @param int[] $itemIds empty = every FITEM item
     * @param int[] $userIds empty = everyone listed
     * @param int|null $headId the app's signed-in head: only that head's own entries
     */
    public function report(array $itemIds, array $userIds, string $fromDate, string $toDate, ?int $headId = null): array
    {
        $people = $this->people();
        $wanted = array_flip(array_map('intval', $userIds));
        $picked = fn (?int $id) => $id !== null && ($wanted === [] || isset($wanted[$id]));

        $entries = [];
        foreach ($this->wastage->fitemEntries($itemIds, $fromDate, $toDate) as $row) {
            if ($row['side'] === 'out') {
                $personId = $row['_given_to'];
                $dealtWith = $row['_given_by'];
                $listed = $personId !== null && ($people[$personId]['out'] ?? false);
            } else {
                $personId = $row['_given_by'];
                $dealtWith = $row['_given_to'];
                $listed = $personId !== null && ($people[$personId]['in'] ?? false);
            }
            if (! $listed || ! $picked($personId) || ($headId !== null && $dealtWith !== $headId)) {
                continue;
            }
            $entries[] = [
                'side' => $row['side'],
                'user_id' => $personId,
                'user_name' => $people[$personId]['name'],
                'source' => $row['source'],
                'id' => $row['id'],
                'item_id' => $row['item_id'],
                'item_name' => $row['item_name'],
                'grams' => $row['grams'],
                'touch' => $row['touch'],
                'mtouch' => $row['mtouch'],
                'purity' => $row['purity'],
                'wastage' => $row['wastage'],
                'given_by' => $row['given_by'],
                'given_to' => $row['given_to'],
                'remarks' => $row['remarks'],
                'added_at' => $row['added_at'],
            ];
        }

        $out = $this->section(array_values(array_filter($entries, fn ($e) => $e['side'] === 'out')));
        $in = $this->section(array_values(array_filter($entries, fn ($e) => $e['side'] === 'in')));

        $total = [];
        foreach ([...self::FIGURES, 'grams_with_wastage'] as $key) {
            $total[$key] = $this->round(bcsub($out[$key], $in[$key], self::SCALE));
        }

        return [
            'item_ids' => array_values(array_map('intval', $itemIds)),
            'user_ids' => array_values(array_map('intval', $userIds)),
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'out' => $out,
            'in' => $in,
            'total' => $total,
            'entries' => $entries,
            // The Users filter: everyone either switch lists, by name.
            'users' => collect($people)
                ->map(fn (array $p, int $id) => ['user_id' => $id, 'name' => $p['name'], 'out' => $p['out'], 'in' => $p['in']])
                ->sortBy(fn (array $p) => strtoupper($p['name']))
                ->values()->all(),
            'items' => $this->wastage->fitemItems(),
        ];
    }

    /** True when the item is a FITEM item (the Items filter offers no other). */
    public function isFitemItem(int $itemId): bool
    {
        return $this->wastage->itemBelongs('fitem', $itemId);
    }

    /**
     * The users either switch lists, keyed by user id.
     *
     * @return array<int, array{name: string, out: bool, in: bool}>
     */
    private function people(): array
    {
        // user_details.role_id is a varchar and roles.id a bigint: compare as text.
        $adminRoles = CompanyDb::table('roles')->whereRaw('upper(role) = ?', ['ADMIN'])->pluck('id')
            ->map(fn ($id) => (string) $id)->all();

        return CompanyDb::table('user_details')
            ->where(fn ($q) => $q->where('is_customerfitem_cal_enabled', true)->orWhere('is_customerfitem_cal_in_enabled', true))
            ->where(fn ($q) => $q->where('is_delete', false)->orWhereNull('is_delete'))
            ->when($adminRoles !== [], fn ($q) => $q->where(fn ($w) => $w->whereNotIn('role_id', $adminRoles)->orWhereNull('role_id')))
            ->get(['user_id', 'name', 'user_name', 'is_customerfitem_cal_enabled', 'is_customerfitem_cal_in_enabled'])
            ->mapWithKeys(fn ($u) => [(int) $u->user_id => [
                'name' => (string) ($u->name ?: $u->user_name),
                'out' => (bool) $u->is_customerfitem_cal_enabled,
                'in' => (bool) $u->is_customerfitem_cal_in_enabled,
            ]])
            ->all();
    }

    /** One table: a row per person with their totals, and the table's totals. */
    private function section(array $entries): array
    {
        $rows = [];
        $sums = array_fill_keys(self::FIGURES, '0');
        foreach ($entries as $entry) {
            $id = $entry['user_id'];
            $rows[$id] ??= ['user_id' => $id, 'name' => $entry['user_name'], 'entries' => 0] + array_fill_keys(self::FIGURES, '0');
            $rows[$id]['entries']++;
            foreach (self::FIGURES as $key) {
                $rows[$id][$key] = bcadd($rows[$id][$key], $entry[$key], self::SCALE);
                $sums[$key] = bcadd($sums[$key], $entry[$key], self::SCALE);
            }
        }

        $rows = array_map(function (array $row) {
            foreach (self::FIGURES as $key) {
                $row[$key] = $this->round($row[$key]);
            }

            return $row;
        }, array_values($rows));
        // Total Grams high to low, then by name.
        usort($rows, fn (array $a, array $b) => bccomp($b['grams'], $a['grams'], 3) ?: strcasecmp($a['name'], $b['name']));

        return [
            'rows' => $rows,
            'count' => count($rows),
            ...array_map(fn (string $sum) => $this->round($sum), $sums),
            'grams_with_wastage' => $this->round(bcadd($sums['grams'], $sums['wastage'], self::SCALE)),
        ];
    }

    /** Half away from zero, to 3 decimals. */
    private function round(string $value): string
    {
        $negative = bccomp($value, '0', self::SCALE) < 0;
        $rounded = $negative ? bcsub($value, '0.0005', 3) : bcadd($value, '0.0005', 3);

        return $negative && bccomp($rounded, '0', 3) === 0 ? '0.000' : $rounded;
    }
}
