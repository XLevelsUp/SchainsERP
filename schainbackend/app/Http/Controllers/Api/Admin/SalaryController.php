<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeadEmployeeMapping;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\SalaryDetail;
use App\Models\SalaryGiven;
use App\Models\UserDetail;
use App\Support\SalaryCashLink;
use App\Support\SalaryRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Salary (agreed 2026-12-10) — admin console only, /api/v1/admin/salary/*
|--------------------------------------------------------------------------
| The legacy Salary Components, Salary Details and Salary Given Details
| screens.
|
|  - Every list load needs the special password (routes/admin.php), like the
|    company group's pages: salaries are sensitive. Each list comes whole in
|    one response (with the form's options) and the page filters and pages it,
|    so moving between pages doesn't ask again. Saves answer with the saved
|    row, so the page updates without reloading.
|  - Deletes need the special password, like every console delete.
|  - Salary Components: create, edit, delete (refused while a period uses it).
|  - Salary Details: create, delete; no edit (legacy). Working days and the
|    total are worked out here (App\Support\SalaryRules), never taken from
|    the request. Since 2026-12-17 saving also writes the period's cash entry
|    (type SALARY, the person -> the Head picked on the form;
|    App\Support\SalaryCashLink), and a period with one can't be deleted.
|  - Salary Given Details: create (MANUAL, no cash moves); no edit or delete
|    (legacy). Cash Out to a salary person writes CASH rows itself
|    (App\Support\SalaryGivenSync).
|--------------------------------------------------------------------------
*/
class SalaryController extends Controller
{
    // ---- Salary Components ----------------------------------------------------

    public function components(): JsonResponse
    {
        return $this->ok('Salary components retrieved successfully', [
            'components' => SalaryComponent::orderBy('component_id')->get()->map(fn ($c) => $this->componentRow($c)),
        ]);
    }

    public function storeComponent(Request $request): JsonResponse
    {
        $data = $this->validateComponent($request);
        // Re-read, so database defaults (is_active) come back too.
        $component = SalaryComponent::create($data)->refresh();

        return $this->ok('Salary component created successfully', $this->componentRow($component), 201);
    }

    public function updateComponent(Request $request, int $component): JsonResponse
    {
        $row = SalaryComponent::find($component);
        if (!$row) {
            return $this->notFound('Salary component not found');
        }

        $row->update($this->validateComponent($request, $row));

        return $this->ok('Salary component updated successfully', $this->componentRow($row->fresh()));
    }

    public function destroyComponent(int $component): JsonResponse
    {
        $row = SalaryComponent::find($component);
        if (!$row) {
            return $this->notFound('Salary component not found');
        }

        $used = $row->salaryDetails()->count();
        if ($used > 0) {
            $message = "{$row->component_name} is the salary type of {$used} salary period" . ($used === 1 ? '' : 's')
                . ", so it can't be deleted. Switch it off instead.";

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['component' => [$message]],
            ], 422);
        }

        $row->delete();

        return $this->ok('Salary component deleted successfully', null);
    }

    private function validateComponent(Request $request, ?SalaryComponent $existing = null): array
    {
        // Names are kept upper case, as the legacy list shows them.
        if ($request->has('component_name')) {
            $request->merge(['component_name' => mb_strtoupper(trim((string) $request->input('component_name')))]);
        }

        $required = $existing ? 'sometimes' : 'required';

        return $request->validate([
            'component_name' => [
                $required, 'string', 'max:100',
                Rule::unique('salary_components', 'component_name')->ignore($existing?->component_id, 'component_id'),
            ],
            'percentage' => [$required, 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'is_active' => 'sometimes|boolean',
        ], [
            'component_name.unique' => 'Another component already has this name.',
            'percentage.regex' => 'Percentage must be a number from 0 to 100 with up to 2 decimals.',
            'percentage.max' => 'Percentage must be a number from 0 to 100 with up to 2 decimals.',
            'percentage.min' => 'Percentage must be a number from 0 to 100 with up to 2 decimals.',
        ]);
    }

    private function componentRow(SalaryComponent $c): array
    {
        return [
            'component_id' => $c->component_id,
            'component_name' => $c->component_name,
            'percentage' => (string) $c->percentage,
            'is_active' => (bool) $c->is_active,
            'created_at' => $c->created_at?->toDateTimeString(),
            'updated_at' => $c->updated_at?->toDateTimeString(),
        ];
    }

    // ---- Salary Details --------------------------------------------------------

    public function details(): JsonResponse
    {
        $rows = SalaryDetail::with(self::DETAIL_RELATIONS)
            ->orderByDesc('from_date')
            ->orderByDesc('salary_id')
            ->get();

        return $this->ok('Salary details retrieved successfully', [
            'details' => $rows->map(fn ($d) => $this->detailRow($d)),
            'employees' => $this->salaryPeople(withHeads: true),
            'components' => SalaryComponent::orderBy('component_id')->get()->map(fn ($c) => $this->componentRow($c)),
            'heads' => $this->heads(),
        ]);
    }

    private const DETAIL_RELATIONS = [
        'employee:user_id,name,user_name',
        'component:component_id,component_name',
        'head:user_id,name,user_name',
        'addedByAdmin:id,name',
    ];

    public function storeDetail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', $this->salaryPersonRule()],
            // The head that stands for the company in the period's cash entry (2026-12-17).
            'head_id' => ['required', 'integer', 'different:employee_id', $this->activeHeadRule()],
            'salary_component_id' => [
                'required', 'integer',
                Rule::exists('salary_components', 'component_id')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'from_date' => 'required|date_format:Y-m-d',
            'to_date' => 'required|date_format:Y-m-d|after_or_equal:from_date',
            'leave_days' => 'nullable|integer|min:0|max:366',
            // Whole rupees (2026-12-08). Blank = the person's per-day salary.
            'per_day_salary' => 'nullable|integer|min:0|max:99999999',
        ], [
            'employee_id.exists' => 'Choose a salary person.',
            'head_id.required' => 'Choose the head that pays this salary.',
            'head_id.exists' => 'Choose an active head.',
            'head_id.different' => 'The head and the employee must be different people.',
            'salary_component_id.exists' => 'Choose an active salary type.',
            'to_date.after_or_equal' => 'To Date must be on or after From Date.',
            'per_day_salary.integer' => 'Per day salary must be in whole rupees, with no decimals.',
        ]);

        $from = CarbonImmutable::createFromFormat('Y-m-d', $data['from_date'])->startOfDay();
        $to = CarbonImmutable::createFromFormat('Y-m-d', $data['to_date'])->startOfDay();
        $leave = (int) ($data['leave_days'] ?? 0);

        if (SalaryRules::calendarDays($from, $to) > SalaryRules::MAX_PERIOD_DAYS) {
            throw ValidationException::withMessages(['to_date' => ['A salary period can be at most ' . SalaryRules::MAX_PERIOD_DAYS . ' days.']]);
        }
        $leaveable = SalaryRules::leaveableDays($from, $to);
        if ($leave > $leaveable) {
            throw ValidationException::withMessages([
                'leave_days' => ["Leave days can't be more than {$leaveable}, the days in this period that aren't Sundays (Sundays are always paid)."],
            ]);
        }

        $detail = DB::transaction(function () use ($data, $from, $to, $leave, $request) {
            // Lock the person (so two saves of the same period can't both pass
            // the overlap check) and the head, in user id order, so this can't
            // deadlock with a cash entry between the same two people.
            $locked = UserDetail::whereIn('user_id', [$data['employee_id'], $data['head_id']])
                ->orderBy('user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');
            $employee = $locked->get((int) $data['employee_id']);
            $head = $locked->get((int) $data['head_id']);
            if (!$employee || !$head) {
                throw (new ModelNotFoundException())->setModel(UserDetail::class);
            }

            $overlap = SalaryDetail::where('employee_id', $employee->user_id)
                ->where('salary_component_id', $data['salary_component_id'])
                ->whereDate('from_date', '<=', $to->toDateString())
                ->whereDate('to_date', '>=', $from->toDateString())
                ->orderBy('from_date')
                ->first();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'from_date' => [sprintf(
                        '%s already has this salary type from %s to %s, which overlaps this period.',
                        $employee->name ?: $employee->user_name,
                        $overlap->from_date->format('d-M-Y'),
                        $overlap->to_date->format('d-M-Y'),
                    )],
                ]);
            }

            $perDay = array_key_exists('per_day_salary', $data) && $data['per_day_salary'] !== null
                ? (int) $data['per_day_salary']
                : (int) round((float) $employee->per_day_salary);
            $working = SalaryRules::workingDays($from, $to, $leave);

            $detail = SalaryDetail::create([
                'employee_id' => $employee->user_id,
                'salary_component_id' => $data['salary_component_id'],
                'head_id' => $head->user_id,
                'from_date' => $from->toDateString(),
                'to_date' => $to->toDateString(),
                'working_days' => $working,
                'leave_days' => $leave,
                'per_day_salary' => $perDay,
                'total_salary' => SalaryRules::total($working, $perDay),
                'added_by_admin_id' => $request->user()->id,
            ])->refresh();

            // Into Cash Management: the person -> the head; the person's cash goes down by the total.
            $salaryType = SalaryComponent::whereKey($data['salary_component_id'])->value('component_name');
            SalaryCashLink::recordGenerated($detail, $employee, $head, $salaryType);

            return $detail;
        });

        $detail->load(self::DETAIL_RELATIONS);

        return $this->ok('Salary details saved successfully', $this->detailRow($detail), 201);
    }

    public function destroyDetail(int $detail): JsonResponse
    {
        $row = SalaryDetail::find($detail);
        if (!$row) {
            return $this->notFound('Salary details not found');
        }

        // Agreed 2026-12-17: once its cash entry is in Cash Management, a
        // period stays (cash entries can't be deleted either).
        if ($row->cash_txn_id) {
            $message = "This salary is already in Cash Management (entry #{$row->cash_txn_id}), so it can't be deleted.";

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => ['salary' => [$message]],
            ], 422);
        }

        $row->delete();

        return $this->ok('Salary details deleted successfully', null);
    }

    private function detailRow(SalaryDetail $d): array
    {
        return [
            'salary_id' => $d->salary_id,
            'employee_id' => $d->employee_id,
            'employee_name' => $d->employee?->name ?: $d->employee?->user_name,
            'salary_component_id' => $d->salary_component_id,
            'salary_type' => $d->component?->component_name,
            'head_id' => $d->head_id,
            'head_name' => $d->head?->name ?: $d->head?->user_name,
            'cash_txn_id' => $d->cash_txn_id,
            'from_date' => $d->from_date?->toDateString(),
            'to_date' => $d->to_date?->toDateString(),
            'working_days' => (int) $d->working_days,
            'leave_days' => (int) $d->leave_days,
            'per_day_salary' => (int) $d->per_day_salary,
            'total_salary' => (string) $d->total_salary,
            'added_by_name' => $d->addedByAdmin?->name,
            'created_at' => $d->created_at?->toDateTimeString(),
        ];
    }

    // ---- Salary Given Details -------------------------------------------------

    public function given(): JsonResponse
    {
        $rows = SalaryGiven::with(['employee:user_id,name,user_name', 'addedByUser:user_id,name,user_name', 'addedByAdmin:id,name'])
            ->orderByDesc('given_date')
            ->orderByDesc('given_id')
            ->get();

        return $this->ok('Salary given details retrieved successfully', [
            'given' => $rows->map(fn ($g) => $this->givenRow($g)),
            'employees' => $this->salaryPeople(),
        ]);
    }

    public function storeGiven(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', $this->salaryPersonRule()],
            'given_date' => 'required|date_format:Y-m-d',
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'remarks' => 'nullable|string|max:500',
        ], [
            'employee_id.exists' => 'Choose a salary person.',
            'amount.gt' => 'Amount must be more than 0.',
            'amount.regex' => 'Amount must be in rupees with up to 2 decimals.',
        ]);

        $given = SalaryGiven::create([
            'employee_id' => $data['employee_id'],
            'given_date' => $data['given_date'],
            'amount' => $data['amount'],
            'remarks' => filled($data['remarks'] ?? null) ? trim($data['remarks']) : null,
            'source' => SalaryGiven::SOURCE_MANUAL,
            'added_by_admin_id' => $request->user()->id,
        ]);
        $given->load(['employee:user_id,name,user_name', 'addedByAdmin:id,name']);

        return $this->ok('Salary given saved successfully', $this->givenRow($given), 201);
    }

    private function givenRow(SalaryGiven $g): array
    {
        return [
            'given_id' => $g->given_id,
            'employee_id' => $g->employee_id,
            'employee_name' => $g->employee?->name ?: $g->employee?->user_name,
            'given_date' => $g->given_date?->toDateString(),
            'amount' => (string) $g->amount,
            'remarks' => $g->remarks,
            'source' => $g->source,
            'cash_txn_id' => $g->cash_txn_id,
            'added_by_name' => $g->source === SalaryGiven::SOURCE_CASH
                ? ($g->addedByUser?->name ?: $g->addedByUser?->user_name)
                : $g->addedByAdmin?->name,
            'created_at' => $g->created_at?->toDateTimeString(),
        ];
    }

    // ---- shared -------------------------------------------------------------------

    /**
     * Salary people (is_salary_person, not deleted), for the forms and
     * filters. Salary Details also gets each one's heads (Head lists; there
     * are no separate Cash heads since 2026-12-17): its Head field starts on
     * the person's first one.
     */
    private function salaryPeople(bool $withHeads = false): array
    {
        $people = UserDetail::where('is_salary_person', true)
            ->where('is_delete', false)
            ->orderBy('name')
            ->get(['user_id', 'name', 'user_name', 'is_active', 'per_day_salary', 'monthly_basic_salary']);

        $heads = $withHeads
            ? HeadEmployeeMapping::whereIn('employee_id', $people->pluck('user_id'))
                ->orderBy('id')
                ->get(['employee_id', 'head_id'])
                ->groupBy('employee_id')
            : collect();

        return $people
            ->map(fn ($u) => [
                'user_id' => $u->user_id,
                'name' => $u->name ?: $u->user_name,
                'user_name' => $u->user_name,
                'is_active' => (bool) $u->is_active,
                'per_day_salary' => (int) round((float) $u->per_day_salary),
                'monthly_basic_salary' => $u->monthly_basic_salary,
            ] + ($withHeads ? [
                'head_ids' => ($heads->get($u->user_id) ?? collect())
                    ->pluck('head_id')->map(fn ($id) => (int) $id)->values()->all(),
            ] : []))
            ->all();
    }

    /** Active HEAD users (by role name), for Salary Details' Head field. */
    private function heads(): array
    {
        return UserDetail::whereIn('role_id', $this->headRoleIds())
            ->where('is_delete', false)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['user_id', 'name', 'user_name'])
            ->map(fn ($u) => ['user_id' => $u->user_id, 'name' => $u->name ?: $u->user_name])
            ->all();
    }

    private function activeHeadRule(): \Illuminate\Validation\Rules\Exists
    {
        $headRoleIds = $this->headRoleIds();

        return Rule::exists('user_details', 'user_id')
            ->where(fn ($q) => $q->whereIn('role_id', $headRoleIds)->where('is_delete', false)->where('is_active', true));
    }

    /**
     * HEAD role ids as strings: user_details.role_id is a varchar and roles.id
     * a bigint, so PostgreSQL can't compare them in a join or subquery.
     */
    private function headRoleIds(): array
    {
        return Role::whereRaw('UPPER(role) = ?', ['HEAD'])->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    private function salaryPersonRule(): \Illuminate\Validation\Rules\Exists
    {
        // A closure, so the booleans bind as booleans on every database.
        return Rule::exists('user_details', 'user_id')
            ->where(fn ($q) => $q->where('is_salary_person', true)->where('is_delete', false));
    }

    private function ok(string $message, mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }

    private function notFound(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], 404);
    }
}
