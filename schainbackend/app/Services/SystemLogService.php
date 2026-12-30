<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\SystemLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SystemLogService
{
    /**
     * Sensitive fields that must be masked before storing payloads.
     */
    protected static array $sensitiveKeys = [
        'password',
        'password_confirmation',
        'confirm_password',
        'new_password',
        'new_password_confirmation',
        'confirm_new_password',
        'otp',
        'token',
        'access_token',
        'secret',
        'authorization',
        // Admin console secrets (AdminAccountController, RequireSpecialPassword).
        'current_password',
        'special_password',
        'special_password_confirmation',
        'current_special_password',
        // A company's admin, set from the master console.
        'admin_password',
        'admin_password_confirmation',
        'admin_special_password',
        'admin_special_password_confirmation',
        'x-special-password',
    ];

    /**
     * Record a system audit log entry.
     *
     * @param string $module 'CASH' or 'STOCK'
     * @param string $action Specific action e.g. 'STOCK_OUT', 'CASH_IN', 'GMS_OUT'
     * @param int|null $userId Acting user ID
     * @param int|null $referenceId Primary key of target transaction
     * @param string|null $referenceTable Table name e.g. 'stock_details'
     * @param string|null $description Human-readable message
     * @param array|null $payload Request data (will be automatically sanitized)
     * @param array|null $metadata Contextual summary (totals, grams, balances)
     * @param int|null $adminId Acting admin console account (admins.id), for ADMIN entries
     * @param int|null $masterId Acting master console account (masters.id), for MASTER entries
     * @return SystemLog|null
     */
    public static function log(
        string $module,
        string $action,
        ?int $userId = null,
        ?int $referenceId = null,
        ?string $referenceTable = null,
        ?string $description = null,
        ?array $payload = null,
        ?array $metadata = null,
        ?int $adminId = null,
        ?int $masterId = null
    ): ?SystemLog {
        try {
            $sanitizedPayload = $payload ? self::sanitize($payload) : null;

            $ipAddress = null;
            $userAgent = null;

            if (function_exists('request') && request()) {
                $ipAddress = request()->ip();
                $userAgent = request()->userAgent();

                // The actor comes from the token. An admin goes in admin_id,
                // never user_id: their id is an admins.id, and reading it as
                // a user_details id would credit the entry to whoever has
                // that user_id.
                $actor = request()->user();
                if ($actor instanceof Admin) {
                    $adminId ??= $actor->getKey();
                } elseif ($actor instanceof \App\Models\Master) {
                    $masterId ??= $actor->getKey();
                } elseif (!$userId && $actor) {
                    $userId = $actor->user_id ?? null;
                }
            }

            // Its own (nested) transaction, BACKEND_TODO §16. Callers log
            // inside their open business transaction; there Laravel turns
            // this into a SAVEPOINT, so a failed insert rolls back only the
            // log row. Without it, PostgreSQL aborts the whole transaction on
            // the failed statement, every later statement fails, and the
            // business write is silently rolled back at COMMIT.
            return DB::transaction(fn () => SystemLog::create([
                'module' => strtoupper($module),
                'action' => strtoupper($action),
                'user_id' => $userId,
                'admin_id' => $adminId,
                'master_id' => $masterId,
                'reference_id' => $referenceId,
                'reference_table' => $referenceTable,
                'description' => $description,
                'payload' => $sanitizedPayload,
                'metadata' => $metadata,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'created_at' => now(),
            ]));
        } catch (\Throwable $e) {
            Log::error('SystemLogService::log failed to record log', [
                'module' => $module,
                'action' => $action,
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Recursively mask sensitive fields.
     */
    protected static function sanitize(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::$sensitiveKeys, true)) {
                $sanitized[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $sanitized[$key] = self::sanitize($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
