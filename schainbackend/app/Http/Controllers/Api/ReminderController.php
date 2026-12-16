<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ScopesRecordAccess;
use App\Http\Controllers\Controller;
use App\Models\Reminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reminders: the Stocks page's View Notes and the Dashboard's Reminders
 * (2026-12-16, BACKEND_TODO §8 a–d).
 *
 *  - A user sees and changes only their own notes: added by them or
 *    assigned to them (agreed 2026-12-16). Anyone else's note is a 404.
 *  - Every response has the { success, message, data } envelope.
 *  - Every row has the same shape: `added_by` / `assign_to` are ids, with
 *    `added_by_name` / `assign_to_name` beside them (the relations used to
 *    overwrite the ids with whole user rows, cash balances included).
 *  - `remainder_at` is a plain YYYY-MM-DD.
 *
 * Open notes first, the earliest due first.
 */
class ReminderController extends Controller
{
    use ScopesRecordAccess;

    public function index(Request $request): JsonResponse
    {
        $rows = $this->mine($request)
            ->with(['addedBy:user_id,name', 'assignTo:user_id,name'])
            ->orderBy('is_completed')
            ->orderByRaw('remainder_at IS NULL')
            ->orderBy('remainder_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Reminder $reminder) => $this->row($reminder))
            ->values();

        return $this->ok('Reminders retrieved.', $rows);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description' => 'required|string',
            'assign_to' => 'required|exists:user_details,user_id',
            'remainder_at' => 'nullable|date',
        ]);

        $reminder = new Reminder($validated);
        $reminder->added_by = $this->actingUserId($request);
        $reminder->save();

        return $this->ok('Reminder created.', $this->fresh($reminder), 201);
    }

    public function show(Request $request, $id): JsonResponse
    {
        $reminder = $this->findMine($request, $id);

        return $reminder ? $this->ok('Reminder retrieved.', $this->fresh($reminder)) : $this->notFound();
    }

    public function update(Request $request, $id): JsonResponse
    {
        $reminder = $this->findMine($request, $id);
        if (!$reminder) {
            return $this->notFound();
        }

        $validated = $request->validate([
            'description' => 'sometimes|string',
            'is_completed' => 'sometimes|boolean',
            'assign_to' => 'sometimes|exists:user_details,user_id',
            'remainder_at' => 'sometimes|date',
            'is_viewed' => 'sometimes|boolean',
        ]);

        $reminder->update($validated);

        return $this->ok('Reminder updated.', $this->fresh($reminder));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $reminder = $this->findMine($request, $id);
        if (!$reminder) {
            return $this->notFound();
        }

        $reminder->delete();

        return $this->ok('Reminder deleted.', null);
    }

    /** Notes the signed-in user added or was assigned. */
    private function mine(Request $request): Builder
    {
        $userId = $this->actingUserId($request);

        return Reminder::query()->where(fn ($q) => $q->where('added_by', $userId)->orWhere('assign_to', $userId));
    }

    private function findMine(Request $request, $id): ?Reminder
    {
        return ctype_digit((string) $id) ? $this->mine($request)->whereKey((int) $id)->first() : null;
    }

    private function fresh(Reminder $reminder): array
    {
        return $this->row($reminder->fresh(['addedBy:user_id,name', 'assignTo:user_id,name']));
    }

    private function row(Reminder $reminder): array
    {
        return [
            'id' => (int) $reminder->id,
            'description' => $reminder->description,
            'is_completed' => (bool) $reminder->is_completed,
            'is_viewed' => (bool) $reminder->is_viewed,
            'added_by' => $reminder->getAttribute('added_by') !== null ? (int) $reminder->getAttribute('added_by') : null,
            'added_by_name' => $reminder->addedBy?->name,
            'assign_to' => $reminder->getAttribute('assign_to') !== null ? (int) $reminder->getAttribute('assign_to') : null,
            'assign_to_name' => $reminder->assignTo?->name,
            'remainder_at' => $reminder->remainder_at?->format('Y-m-d'),
            'created_at' => $reminder->created_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Reminder not found.'], 404);
    }
}
