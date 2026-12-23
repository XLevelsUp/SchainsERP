<?php

namespace App\Support;

/**
 * The one switch for the special password (2026-12-23, for development).
 *
 *   SPECIAL_PASSWORD_ENABLED=false   in .env: no screen asks for it and no
 *                                    endpoint checks it (both logins)
 *
 * Read by the only two checks there are, RequireSpecialPassword (console,
 * `special.password`) and EnsureCompanyPassword (app company pages,
 * `company.password`), and sent to the frontend on every API response in the
 * X-Special-Password-Required header (AnnounceSpecialPassword), which makes
 * SpecialPasswordDialog and the inline password fields step aside.
 *
 * A production server always asks, whatever .env says (as ProductionSafety
 * forces debug off). The app's login-password prompt for deletes is a
 * different check (EnsureLoginPassword) and is not affected.
 */
class SpecialPassword
{
    /** Response header telling the frontend whether to ask: "1" or "0". */
    public const REQUIRED_HEADER = 'X-Special-Password-Required';

    public static function enabled(): bool
    {
        if (app()->environment('production')) {
            return true;
        }

        return (bool) config('app.special_password_enabled', true);
    }
}
