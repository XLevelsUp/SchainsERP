<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ColumnPreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The signed-in account's column setup for the listing tables (2026-12-08),
 * in both realms: /api/v1/column-preferences for app users and
 * /api/v1/admin/column-preferences for the admin console.
 *
 * The owner always comes from the token, never from the request, so nobody
 * can read or change another account's setup. It is a display setting: no
 * special password and no audit log entry.
 */
class ColumnPreferenceController extends Controller
{
    private const TABLE_KEY = '/^[a-z0-9][a-z0-9-]{0,79}$/';

    /** Every table the account has set up, keyed by table. */
    public function index(Request $request): JsonResponse
    {
        $preferences = $this->own($request)->get()
            ->mapWithKeys(fn (ColumnPreference $p) => [$p->table_key => $this->present($p)]);

        return response()->json([
            'success' => true,
            'message' => 'Column preferences retrieved successfully.',
            // An object even when empty.
            'data' => (object) $preferences->all(),
        ]);
    }

    public function update(Request $request, string $tableKey): JsonResponse
    {
        $validator = Validator::make(
            ['table_key' => $tableKey] + $request->only('hidden', 'order'),
            [
                'table_key' => ['required', 'regex:' . self::TABLE_KEY],
                'hidden' => ['present', 'array', 'max:60'],
                'hidden.*' => ['string', 'max:60', 'regex:/^[A-Za-z0-9_]+$/', 'distinct'],
                'order' => ['present', 'array', 'max:60'],
                'order.*' => ['string', 'max:60', 'regex:/^[A-Za-z0-9_]+$/', 'distinct'],
            ],
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        [$column, $id] = $this->owner($request);

        $preference = ColumnPreference::updateOrCreate(
            [$column => $id, 'table_key' => $tableKey],
            [
                'hidden_columns' => array_values($request->input('hidden', [])),
                'column_order' => array_values($request->input('order', [])),
            ],
        );

        return response()->json([
            'success' => true,
            'message' => 'Column preferences saved.',
            'data' => $this->present($preference),
        ]);
    }

    /** Back to the screen's default columns. */
    public function destroy(Request $request, string $tableKey): JsonResponse
    {
        $this->own($request)->where('table_key', $tableKey)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Column preferences reset.',
            'data' => null,
        ]);
    }

    /** @return array{0: string, 1: int} the owning column and the account's id */
    private function owner(Request $request): array
    {
        $account = $request->user();

        return $account instanceof Admin
            ? ['admin_id', (int) $account->getKey()]
            : ['user_id', (int) $account->getKey()];
    }

    private function own(Request $request): Builder
    {
        [$column, $id] = $this->owner($request);

        return ColumnPreference::query()->where($column, $id);
    }

    private function present(ColumnPreference $preference): array
    {
        return [
            'hidden' => $preference->hidden_columns ?? [],
            'order' => $preference->column_order ?? [],
        ];
    }
}
