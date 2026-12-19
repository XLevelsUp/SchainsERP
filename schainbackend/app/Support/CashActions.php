<?php

namespace App\Support;

use App\Models\Role;
use App\Models\UserDetail;

/**
 * Which Cash Management actions a role's users can take (agreed 2026-12-19).
 *
 * Cash Management's seven buttons follow the role of the user picked in its
 * Users dropdown, and the save endpoints refuse an action that role doesn't
 * allow, from any screen (EnsureCashActionAllowed): the standalone gold pages
 * and the Stocks page's Cash Out included.
 *
 * Kept per role in roles.cash_actions and changed on the console's Roles page
 * (no special password; audited as ROLE_CASH_ACTIONS_CHANGE). A role that was
 * never set gets its starting values: SALARY = PAY and RECEIVE only, every
 * other role (HEAD, PURCHASE, CUSTOMER, EMPLOYEE and any new one) all seven.
 * An empty list = no buttons.
 *
 * Editing or correcting an existing entry is not checked: it fixes a record
 * that was allowed when it was made.
 */
final class CashActions
{
    public const PAY = 'PAY';
    public const PURCHASE_GOLD = 'PURCHASE_GOLD';
    public const GOLD_TO_CASH = 'GOLD_TO_CASH';
    public const RECEIVE = 'RECEIVE';
    public const CASH_TO_GOLD = 'CASH_TO_GOLD';
    public const SALE_GOLD = 'SALE_GOLD';
    public const AUTO_ENTRY = 'AUTO_ENTRY';

    /** Every action, in the order of Cash Management's buttons. */
    public const ALL = [
        self::PAY,
        self::PURCHASE_GOLD,
        self::GOLD_TO_CASH,
        self::RECEIVE,
        self::CASH_TO_GOLD,
        self::SALE_GOLD,
        self::AUTO_ENTRY,
    ];

    public const LABELS = [
        self::PAY => 'PAY',
        self::PURCHASE_GOLD => 'Purchase Gold',
        self::GOLD_TO_CASH => 'Gold To Cash',
        self::RECEIVE => 'RECEIVE',
        self::CASH_TO_GOLD => 'Cash To Gold',
        self::SALE_GOLD => 'Sale Gold',
        self::AUTO_ENTRY => 'Auto Entry',
    ];

    /** Starting values by role name, for a role whose list was never set. */
    private const DEFAULTS = [
        'SALARY' => [self::PAY, self::RECEIVE],
    ];

    /** A role's allowed actions, in button order. No role = all of them. */
    public static function forRole(?Role $role): array
    {
        if ($role === null) {
            return self::ALL;
        }

        $saved = $role->cash_actions;
        if (!is_array($saved)) {
            $saved = self::DEFAULTS[strtoupper(trim((string) $role->role))] ?? self::ALL;
        }

        return array_values(array_intersect(self::ALL, $saved));
    }

    /** The allowed actions of a user's role, or null when there's no such user. */
    public static function forUser(int $userId): ?array
    {
        $roleId = UserDetail::whereKey($userId)->value('role_id');
        if ($roleId === null && !UserDetail::whereKey($userId)->exists()) {
            return null;
        }

        // user_details.role_id is text, roles.id an integer.
        $role = is_numeric($roleId) ? Role::find((int) $roleId) : null;

        return self::forRole($role);
    }

    /** Why $userId can't take $action, or null when they can (or don't exist: validation says so). */
    public static function refusal(int $userId, string $action): ?string
    {
        $allowed = self::forUser($userId);
        if ($allowed === null || in_array($action, $allowed, true)) {
            return null;
        }

        $roleId = UserDetail::whereKey($userId)->value('role_id');
        $roleName = is_numeric($roleId) ? Role::whereKey((int) $roleId)->value('role') : null;
        $label = self::LABELS[$action] ?? $action;

        return $roleName
            ? "{$label} isn't allowed for {$roleName} users. Their role's Cash Management buttons are set in the admin console (Roles)."
            : "{$label} isn't allowed for this user.";
    }
}
