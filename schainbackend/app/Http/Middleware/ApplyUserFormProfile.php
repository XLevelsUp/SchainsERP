<?php

namespace App\Http\Middleware;

use App\Models\UserDetail;
use App\Support\UserFormProfiles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the role's user-form profile on admin user create / update
 * (App\Support\UserFormProfiles): input the role doesn't allow — flags it
 * leaves out, sections it doesn't have — is dropped before the controller
 * runs. Nothing outside a role's profile can be set through the API, even
 * by a request the console wouldn't send.
 *
 * The role is the one being saved: role_id from the request, or on an edit
 * that doesn't send one, the user's current role.
 *
 * Runs before RequireSpecialPassword, so dropped head mappings don't ask for
 * the special password.
 */
class ApplyUserFormProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        $roleId = $request->input('role_id');

        if ($request->route('user_detail')) {
            $currentRoleId = UserDetail::where('user_id', $request->route('user_detail'))->value('role_id');

            // Some roles can't be changed once the user exists (ADMIN).
            $requested = ($roleId === null || $roleId === '') ? null : (int) $roleId;
            if ($requested !== null && $currentRoleId !== null && $requested !== (int) $currentRoleId
                && UserFormProfiles::forRoleId($currentRoleId)['lock_role_on_edit']) {
                return response()->json([
                    'success' => false,
                    'message' => "This user's role can't be changed.",
                    'errors' => ['role_id' => ["This user's role can't be changed."]],
                ], 422);
            }

            if ($requested === null) {
                $roleId = $currentRoleId;
            }
        }

        $profile = UserFormProfiles::forRoleId($roleId);

        // No user is created with, or moved to, a role nobody may be given
        // (ADMIN: the admin is the single console login). A user already
        // holding it can still be edited.
        if (!$profile['assignable']) {
            $currentRoleId = $request->route('user_detail')
                ? UserDetail::where('user_id', $request->route('user_detail'))->value('role_id')
                : null;
            if ($currentRoleId === null || (int) $currentRoleId !== (int) $roleId) {
                $message = 'The admin is the console login; no user can be given the ' . $profile['role'] . ' role.';

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'errors' => ['role_id' => [$message]],
                ], 422);
            }
        }

        $drop = UserFormProfiles::disallowedInputs($profile);

        if ($drop !== []) {
            // input() only: except() would copy uploaded files into the input bag.
            $request->replace(Arr::except($request->input(), $drop));
            foreach ($drop as $key) {
                $request->files->remove($key);
            }
        }

        // A role that doesn't sign in (CUSTOMER) has no Name or Password on
        // the form. Its name follows the user name: set on create, and on an
        // edit only when the user name changes, so names saved before (e.g.
        // "Mahalaxmi N") survive other edits. A new one gets a random
        // password nobody knows; an edit keeps the current one.
        if (!$profile['signs_in']) {
            $input = Arr::except($request->input(), ['name']);
            $userName = trim((string) $request->input('user_name', ''));

            if ($request->route('user_detail')) {
                $current = UserDetail::where('user_id', $request->route('user_detail'))->value('user_name');
                if ($userName !== '' && $userName !== $current) {
                    $input['name'] = $userName;
                }
            } else {
                $input['name'] = $userName;
                $input['password'] = Str::random(40);
            }

            // store() requires a mailing name and the column is NOT NULL, but
            // this form has no Name to default it from: a blank one follows
            // the user name too.
            if (trim((string) ($input['mailing_name'] ?? '')) === '' && $userName !== '') {
                $input['mailing_name'] = $userName;
            }

            $request->replace($input);
        }

        $request->attributes->set('user_form_profile', $profile['role']);

        return $next($request);
    }
}
