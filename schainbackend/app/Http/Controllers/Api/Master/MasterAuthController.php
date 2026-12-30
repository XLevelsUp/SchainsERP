<?php

namespace App\Http\Controllers\Api\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\Master;
use App\Services\AuthService;
use App\Services\SystemLogService;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Master console: sign-in, sign-out and the account's own password. */
class MasterAuthController extends Controller
{
    private static function present(Master $master): array
    {
        return [
            'id' => $master->id,
            'name' => $master->name,
            'user_name' => $master->user_name,
            'is_active' => $master->is_active,
            'last_login_at' => $master->last_login_at?->toIso8601String(),
            'password_changed_at' => $master->password_changed_at?->toIso8601String(),
        ];
    }

    private static function log(Master $master, string $action, string $what): void
    {
        SystemLogService::log('MASTER', $action, null, $master->id, 'masters', "Master {$master->name} {$what}.", masterId: $master->id);
    }

    public function login(LoginRequest $request, AuthService $auth): JsonResponse
    {
        $master = $auth->verifyMasterCredentials($request->user_name, $request->password);
        $token = $auth->issueMasterToken($master);
        $master->forceFill(['last_login_at' => now()])->save();
        self::log($master, 'MASTER_LOGIN', 'signed in to the master console');

        return response()->json([
            'success' => true,
            'message' => 'Login successful',
            'data' => ['master' => self::present($master), 'token' => $token, 'token_type' => 'Bearer'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $master = $request->user();
        $master->token()?->revoke();
        self::log($master, 'MASTER_LOGOUT', 'signed out of the master console');

        return response()->json(['success' => true, 'message' => 'Successfully logged out', 'data' => null]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Authenticated master retrieved.', 'data' => self::present($request->user())]);
    }

    /** Needs the current password (route middleware login.password). */
    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate(['password' => AdminPasswordPolicy::passwordRules()]);

        $master = $request->user();
        $master->forceFill([
            'password_hash' => Hash::make($request->input('password')),
            'password_changed_at' => now(),
        ])->save();
        self::log($master, 'MASTER_PASSWORD_CHANGE', 'changed their password');

        return response()->json(['success' => true, 'message' => 'Password changed.', 'data' => self::present($master->fresh())]);
    }
}
