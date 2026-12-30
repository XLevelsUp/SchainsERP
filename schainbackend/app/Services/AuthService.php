<?php

namespace App\Services;

use App\Exceptions\LoginRejectedException;
use App\Models\Admin;
use App\Models\AuthUser;
use App\Models\Master;
use App\Support\AdminAccess;
use App\Support\CompanyContext;
use App\Support\MasterAccess;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Credential checks and token issuing for the app sign-in (AuthController),
 * the admin console's (Admin\AdminAuthController) and the master console's
 * (Master\MasterAuthController).
 *
 * The account decides the company (2026-12-30): nobody picks one. A
 * successful app or admin check leaves the account's company set.
 */
class AuthService
{
    /**
     * App sign-in: a user_details account. Returns it with its role loaded;
     * throws LoginRejectedException (401 / 403) otherwise.
     *
     * Two companies may each have a record with the same user name (a
     * customer of both), but only one of them can be a sign-in account
     * (App\Rules\FreeSignInName), so the password picks the account.
     */
    public function verifyCredentials(string $userName, string $password): AuthUser
    {
        $matches = AuthUser::where('user_name', $userName)->orderBy('user_id')->get()
            ->filter(fn (AuthUser $user) => Hash::check($password, $user->password_hash))
            ->values();

        if ($matches->count() > 1) {
            // Never guess a company.
            Log::warning('Sign-in refused: the same user name and password exist in more than one company.', [
                'user_ids' => $matches->pluck('user_id')->all(),
            ]);
        }

        if ($matches->count() !== 1) {
            throw LoginRejectedException::invalidCredentials();
        }

        $user = $matches->first();

        if (!$user->is_active) {
            throw LoginRejectedException::deactivated();
        }

        $this->enterCompanyOf($user);

        // A role switched off in the admin console locks out everyone on it
        // until it is switched back on (agreed 2026-11-23).
        $user->load('role');
        if ($user->hasInactiveRole()) {
            throw LoginRejectedException::roleDeactivated();
        }

        return $user;
    }

    /**
     * Admin console sign-in: an `admins` account. A user_details account,
     * even a head's, never gets in — it isn't in this table.
     */
    public function verifyAdminCredentials(string $userName, string $password): Admin
    {
        $admin = Admin::where('user_name', $userName)->first();

        if (!$admin || !Hash::check($password, $admin->password_hash)) {
            throw LoginRejectedException::invalidCredentials();
        }

        if (!AdminAccess::isEligible($admin)) {
            throw LoginRejectedException::deactivated();
        }

        $this->enterCompanyOf($admin);

        return $admin;
    }

    /** Master console sign-in: a `masters` account, which has no company. */
    public function verifyMasterCredentials(string $userName, string $password): Master
    {
        $master = Master::where('user_name', $userName)->first();

        if (!$master || !Hash::check($password, $master->password_hash)) {
            throw LoginRejectedException::invalidCredentials();
        }

        if (!$master->is_active) {
            throw LoginRejectedException::deactivated();
        }

        return $master;
    }

    private function enterCompanyOf(AuthUser|Admin $account): void
    {
        if ($account->company_id === null || !$account->hasActiveCompany()) {
            throw LoginRejectedException::companyDeactivated();
        }

        CompanyContext::set((int) $account->company_id);
    }

    /** A token for the operational app: no scopes. */
    public function issueAppToken(AuthUser $user): string
    {
        return $user->createToken('auth_token')->accessToken;
    }

    /** A token for the admin console: `admins` provider, `admin` scope. */
    public function issueAdminToken(Admin $admin): string
    {
        return $admin->createToken(AdminAccess::TOKEN_NAME, [AdminAccess::SCOPE])->accessToken;
    }

    /** A token for the master console: `masters` provider, `master` scope. */
    public function issueMasterToken(Master $master): string
    {
        return $master->createToken(MasterAccess::TOKEN_NAME, [MasterAccess::SCOPE])->accessToken;
    }
}
