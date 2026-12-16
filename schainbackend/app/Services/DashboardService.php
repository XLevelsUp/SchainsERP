<?php

namespace App\Services;

use App\Models\SystemLog;
use App\Models\UserDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Dashboard, the first menu item in both logins (agreed 2026-12-16).
 * Read-only. Every figure comes from the code its report uses, so the two
 * can't drift apart:
 *
 *  - balance: the Stocks page's Head Stocks (live), plus cash and RTGS;
 *  - today: One Day Action's totals for today (ReportService::getOneDayTotals);
 *  - activity: the latest system log entries, as the System Logs page.
 *
 * App: the signed-in user's own balance and today; a head sees everyone's
 * latest actions (users and the admin), anyone else their own.
 * Console: every head's balance, today across all heads, users by role and
 * everyone's latest actions. The console's endpoint needs the special
 * password on every load (routes/admin.php).
 */
class DashboardService
{
    public const ACTIVITY_LIMIT = 15;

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
            'today' => $this->reports->getOneDayTotals(null, $today),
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
        $counts = DB::table('user_details')
            ->where('is_delete', false)
            ->selectRaw('role_id, is_active, COUNT(*) AS users')
            ->groupBy('role_id', 'is_active')
            ->get()
            ->groupBy(fn ($row) => (string) $row->role_id);

        $roleActive = DB::table('roles')->pluck('is_active', 'id')->mapWithKeys(fn ($v, $id) => [(string) $id => (bool) $v]);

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
        return DB::table('roles')->whereRaw('upper(role) <> ?', ['ADMIN'])->orderBy('id')
            ->pluck('role', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);
    }

    public static function isHead(UserDetail $user): bool
    {
        return strtoupper(trim((string) optional($user->role)->role)) === 'HEAD';
    }
}
