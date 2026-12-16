<?php

namespace Tests\Feature;

use App\Models\AuthUser;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\UserDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Reminders (View Notes and the Dashboard), 2026-12-16 / BACKEND_TODO §8:
 * each user sees and changes only notes they added or were assigned, every
 * response has the envelope, and every row the same shape (ids + names).
 */
class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private UserDetail $head;
    private UserDetail $employee;
    private UserDetail $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['role' => 'CUSTOMER']);
        Role::create(['role' => 'EMPLOYEE']);
        Role::create(['role' => 'HEAD']);

        $this->head = $this->makeUser('zz_rem_head', 3);
        $this->employee = $this->makeUser('zz_rem_employee', 2);
        $this->outsider = $this->makeUser('zz_rem_outsider', 3);
    }

    private function makeUser(string $userName, int $roleId): UserDetail
    {
        return UserDetail::create([
            'name' => strtoupper($userName), 'user_name' => $userName, 'password_hash' => Hash::make('login-pass'),
            'address' => '-', 'signature' => '-', 'code' => '-',
            'phone_no' => (string) random_int(6000000000, 9999999999),
            'remarks' => '-', 'proff' => '-', 'role_id' => $roleId, 'mailing_name' => $userName,
            'category_name' => 'BOTH', 'system_id' => 'SYS_' . $userName,
            'is_customerfitem_cal_enabled' => false, 'is_customerfitem_cal_in_enabled' => false,
            'is_active' => true, 'is_delete' => false, 'is_billable' => true,
        ]);
    }

    private function actAs(UserDetail $user): void
    {
        Passport::actingAs(AuthUser::findOrFail($user->user_id));
    }

    private function note(UserDetail $by, UserDetail $to, string $text, ?string $due = null, bool $done = false): Reminder
    {
        return Reminder::create([
            'description' => $text, 'added_by' => $by->user_id, 'assign_to' => $to->user_id,
            'remainder_at' => $due, 'is_completed' => $done,
        ]);
    }

    public function test_a_user_lists_only_notes_they_added_or_were_assigned(): void
    {
        $this->note($this->head, $this->head, 'mine, to me', '2026-12-20');
        $this->note($this->head, $this->employee, 'mine, to the employee', '2026-12-18');
        $this->note($this->employee, $this->head, 'the employee\'s, to me', '2026-12-17');
        $this->note($this->outsider, $this->employee, 'not mine at all', '2026-12-16');

        $this->actAs($this->head);
        $rows = $this->getJson('/api/v1/reminders')->assertOk()
            ->assertJsonPath('success', true)
            ->json('data');

        $this->assertSame(
            ["the employee's, to me", 'mine, to the employee', 'mine, to me'],  // open, earliest due first
            array_column($rows, 'description'),
        );
    }

    public function test_open_notes_come_first_then_the_earliest_due(): void
    {
        $this->note($this->head, $this->head, 'done', '2026-12-01', true);
        $this->note($this->head, $this->head, 'no date');
        $this->note($this->head, $this->head, 'later', '2026-12-30');
        $this->note($this->head, $this->head, 'sooner', '2026-12-10');

        $this->actAs($this->head);
        $rows = $this->getJson('/api/v1/reminders')->assertOk()->json('data');

        $this->assertSame(['sooner', 'later', 'no date', 'done'], array_column($rows, 'description'));
    }

    public function test_every_response_has_the_same_row_shape_with_names(): void
    {
        $this->actAs($this->head);

        $created = $this->postJson('/api/v1/reminders', [
            'description' => 'Call the refiner', 'assign_to' => $this->employee->user_id, 'remainder_at' => '2026-12-20',
        ])->assertStatus(201)->assertJsonPath('success', true)->json('data');

        $this->assertSame($this->head->user_id, $created['added_by']);
        $this->assertSame('ZZ_REM_HEAD', $created['added_by_name']);
        $this->assertSame($this->employee->user_id, $created['assign_to']);
        $this->assertSame('ZZ_REM_EMPLOYEE', $created['assign_to_name']);
        $this->assertSame('2026-12-20', $created['remainder_at']);
        $this->assertFalse($created['is_completed']);
        // No whole user rows (and their balances) any more.
        $this->assertArrayNotHasKey('assign_to_user', $created);

        $updated = $this->putJson("/api/v1/reminders/{$created['id']}", ['is_completed' => true])
            ->assertOk()->json('data');
        $this->assertTrue($updated['is_completed']);
        $this->assertSame('ZZ_REM_EMPLOYEE', $updated['assign_to_name']);

        $listed = $this->getJson('/api/v1/reminders')->json('data.0');
        $shown = $this->getJson("/api/v1/reminders/{$created['id']}")->assertOk()->json('data');
        $this->assertSame(array_keys($created), array_keys($listed));
        $this->assertSame($listed, $shown);
    }

    public function test_someone_elses_note_is_not_found(): void
    {
        $other = $this->note($this->outsider, $this->employee, 'not yours');
        $this->actAs($this->head);

        $this->getJson("/api/v1/reminders/{$other->id}")->assertStatus(404)->assertJsonPath('success', false);
        $this->putJson("/api/v1/reminders/{$other->id}", ['is_completed' => true])->assertStatus(404);
        $this->deleteJson("/api/v1/reminders/{$other->id}", ['current_password' => 'login-pass'])->assertStatus(404);

        $this->assertFalse($other->fresh()->is_completed);
        $this->assertNotNull($other->fresh());
    }

    public function test_the_assignee_can_complete_a_note_they_were_given(): void
    {
        $given = $this->note($this->head, $this->employee, 'Weigh the lot');
        $this->actAs($this->employee);

        $this->putJson("/api/v1/reminders/{$given->id}", ['is_completed' => true])->assertOk();
        $this->assertTrue($given->fresh()->is_completed);
    }

    public function test_deleting_still_needs_the_login_password(): void
    {
        $mine = $this->note($this->head, $this->head, 'delete me');
        $this->actAs($this->head);

        $this->deleteJson("/api/v1/reminders/{$mine->id}")->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->deleteJson("/api/v1/reminders/{$mine->id}", ['current_password' => 'login-pass'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertNull($mine->fresh());
    }

    public function test_bad_input_is_a_422(): void
    {
        $this->actAs($this->head);

        $this->postJson('/api/v1/reminders', ['description' => '', 'assign_to' => 999999, 'remainder_at' => 'not a date'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description', 'assign_to', 'remainder_at']);
    }
}
