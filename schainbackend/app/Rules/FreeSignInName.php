<?php

namespace App\Rules;

use App\Models\AuthUser;
use App\Models\Role;
use App\Support\CompanyContext;
use App\Support\UserFormProfiles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A sign-in user name belongs to one account across every company (agreed
 * 2026-12-30), because the sign-in page asks for no company. Records that
 * never sign in (customers, employees, salary people) may share a name with
 * someone in another company; within a company user_name is unique anyway.
 *
 * The message doesn't say that another company has the name.
 */
class FreeSignInName implements ValidationRule
{
    public function __construct(private readonly mixed $roleId)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !UserFormProfiles::forRoleId($this->roleId)['signs_in']) {
            return;
        }

        $others = AuthUser::where('user_name', $value)
            ->where('company_id', '<>', CompanyContext::id())
            ->get(['user_id', 'company_id', 'role_id']);

        foreach ($others as $other) {
            $signsIn = CompanyContext::run(
                (int) $other->company_id,
                fn () => UserFormProfiles::forRoleName(Role::find($other->role_id)?->role)['signs_in'],
            );
            if ($signsIn) {
                $fail("This user name can't be used. Choose another one.");
                return;
            }
        }
    }
}
