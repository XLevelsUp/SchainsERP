<?php

namespace App\Services;

use App\Support\CompanyDb;
use App\Models\Item;
use App\Models\SystemLog;
use App\Models\UserDetail;
use Illuminate\Support\Collection;

/**
 * The Dashboard, the first menu item in both logins (agreed 2026-12-16).
 * Read-only. Every figure comes from the code its report uses, so the two
 * can't drift apart:
 *
 *  - balance: the Stocks page's Head Stocks (live), plus cash and RTGS;
 *  - today: One Day Action's totals for today (ReportService::getOneDayTotals);
 *  - activity: the latest system log entries, as the System Logs page;
 *  - trend: One Day Action's totals for each of the last TREND_DAYS days
 *    (the charts, 2026-12-16).
 *
 * App: the signed-in user's own balance and today; a head sees everyone's
 * latest actions (users and the admin), anyone else their own.
 * Console: every head's balance, their items added together (items_total),
 * today and the last days across all heads, users by role and everyone's
 * latest actions. The console's endpoint needs the special
 * password on every load (routes/admin.php).
 */
class DashboardService
{
    public const ACTIVITY_LIMIT = 15;

    /** Days in the daily bars, today included (agreed 2026-12-16: the last 7). */
    public const TREND_DAYS = 7;

    public function __construct(private readonly ReportService $reports)
    {
    }

    public function forUser(UserDetail $user): array
    {
        $isHead = self::isHead($user);
        $today = date('Y-m-d'); // One Day Action's "today"

        return [
            'date' => $today,
            'is_head' => $isHead,
            'balance' => $this->balanceOf($user),
            'today' => $this->reports->getOneDayTotals((int) $user->user_id, $today),
            'trend' => $this->reports->getDailyTotals((int) $user->user_id, $this->trendStart($today), $today),
            'activity' => [
                'scope' => $isHead ? 'all' : 'own',
                'rows' => $this->activity($isHead ? null : (int) $user->user_id),
            ],
        ];
    }

    public function forConsole(): array
    {
        $today = date('Y-m-d');
        $roles = $this->roles();
        $headRoleIds = $roles->filter(fn ($name) => strtoupper($name) === 'HEAD')->keys()->all();

        $heads = empty($headRoleIds) ? collect() : UserDetail::query()
            ->where('is_delete', false)
            ->whereIn('role_id', $headRoleIds)
            ->orderBy('name')
            ->get();

        $headRows = $heads->map(fn (UserDetail $head) => [
            'user_id' => (int) $head->user_id,
            'name' => $head->name,
            'is_active' => (bool) $head->is_active,
        ] + $this->balanceOf($head))->values();

        $sum = fn (callable $value, int $decimals) => round((float) $headRows->sum($value), $decimals);

        return [
            'date' => $today,
            'heads' => $headRows->all(),
            'heads_total' => [
                'grams' => $sum(fn ($row) => $row['totals']['grams'], 3),
                'purity' => $sum(fn ($row) => $row['totals']['purity'], 3),
                'cash' => $sum(fn ($row) => $row['cash'], 2),
                'rtgs' => $sum(fn ($row) => $row['rtgs'], 2),
            ],
            'items_total' => $this->itemsTotal($headRows),
            'today' => $this->reports->getOneDayTotals(null, $today),
            'trend' => $this->reports->getDailyTotals(null, $this->trendStart($today), $today),
            'users_by_role' => $this->usersByRole($roles),
            'activity' => [
                'scope' => 'all',
                'rows' => $this->activity(null),
            ],
        ];
    }

    /** Head Stocks (live): the item rows and their totals, then cash and RTGS. */
    private function balanceOf(UserDetail $user): array
    {
        $stocks = $this->reports->getHeadStocks([], (int) $user->user_id);

        return [
            'items' => $stocks['items'],
            'totals' => $stocks['totals'],
            'cash' => round((float) $user->rak_cash_balance, 2),
            'rtgs' => round((float) $user->rak_rtgs_balance, 2),
        ];
    }

    /** The first day of the daily bars: TREND_DAYS days ending today. */
    private function trendStart(string $today): string
    {
        return (new \DateTimeImmutable($today))->modify('-' . (self::TREND_DAYS - 1) . ' days')->format('Y-m-d');
    }

    /**
     * Every head's item rows added together, one row per item, in Orders No
     * order: the console's gold-by-item pie. Summed with bcmath, then shown
     * to 3 decimals as Head Stocks does.
     */
    private function itemsTotal(Collection $headRows): array
    {
        $sums = [];
        foreach ($headRows as $row) {
            foreach ($row['items'] as $item) {
                $id = (int) $item['item_id'];
                $sums[$id] ??= ['item_id' => $id, 'item_name' => $item['item_name'], 'grams' => '0', 'purity' => '0'];
                $sums[$id]['grams'] = bcadd($sums[$id]['grams'], number_format((float) $item['grams'], 4, '.', ''), 4);
                $sums[$id]['purity'] = bcadd($sums[$id]['purity'], number_format((float) $item['purity'], 4, '.', ''), 4);
            }
        }

        $orderNo = Item::whereIn('item_id', array_keys($sums))->pluck('order_no', 'item_id');
        uasort($sums, fn ($a, $b) => [$orderNo[$a['item_id']] ?? PHP_INT_MAX, $a['item_name']]
            <=> [$orderNo[$b['item_id']] ?? PHP_INT_MAX, $b['item_name']]);

        return array_values(array_map(fn ($row) => [
            'item_id' => $row['item_id'],
            'item_name' => $row['item_name'],
            'grams' => round((float) $row['grams'], 3),
            'purity' => round((float) $row['purity'], 3),
        ], $sums));
    }

    /** The latest system log entries: everyone's ($userId null) or one user's own. */
    private function activity(?int $userId): array
    {
        return SystemLog::with(['user:user_id,name', 'admin:id,name'])
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::ACTIVITY_LIMIT)
            ->get()
            ->map(fn (SystemLog $log) => [
                'id' => (int) $log->id,
                'module' => $log->module,
                'action' => $log->action,
                'description' => $log->description,
                'actor' => $log->admin_id !== null
                    ? ($log->admin?->name ?? 'Admin')
                    : ($log->user?->name ?? ($log->user_id !== null ? "User #{$log->user_id}" : 'System')),
                'actor_type' => $log->admin_id !== null ? 'admin' : 'user',
                'created_at' => $log->created_at ? date('Y-m-d H:i:s', strtotime((string) $log->created_at)) : null,
            ])
            ->all();
    }

    /** Every role but ADMIN, with its users (deleted left out), active and switched off. */
    private function usersByRole(Collection $roles): array
    {
        $counts = CompanyDb::table('user_details')
            ->where('is_delete', false)
            ->selectRaw('role_id, is_active, COUNT(*) AS users')
            ->groupBy('role_id', 'is_active')
            ->get()
            ->groupBy(fn ($row) => (string) $row->role_id);

        $roleActive = CompanyDb::table('roles')->pluck('is_active', 'id')->mapWithKeys(fn ($v, $id) => [(string) $id => (bool) $v]);

        return $roles->map(function (string $name, string $id) use ($counts, $roleActive) {
            $rows = $counts->get($id, collect());

            return [
                'role_id' => (int) $id,
                'role' => $name,
                'role_active' => $roleActive->get($id, true),
                'active' => (int) $rows->filter(fn ($r) => (bool) $r->is_active)->sum('users'),
                'inactive' => (int) $rows->reject(fn ($r) => (bool) $r->is_active)->sum('users'),
            ];
        })->values()->all();
    }

    /** Role id (as text, the type of user_details.role_id) => name, ADMIN left out, in id order. */
    private function roles(): Collection
    {
        return CompanyDb::table('roles')->whereRaw('upper(role) <> ?', ['ADMIN'])->orderBy('id')
            ->pluck('role', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);
    }

    public static function isHead(UserDetail $user): bool
    {
        return strtoupper(trim((string) optional($user->role)->role)) === 'HEAD';
    }
}
