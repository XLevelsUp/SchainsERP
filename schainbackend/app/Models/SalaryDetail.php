<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One pay period of one salary person for one component (2026-12-10, the
 * legacy Salary Details screen). Working days = calendar days - leave days
 * (Sundays are never leave); total = working days x per-day salary, the
 * per-day salary being copied when the period is saved (App\Support\SalaryRules).
 * No edit: a wrong period is deleted and entered again.
 *
 * Since 2026-12-17 a saved period also writes a cash entry (type SALARY, the
 * person -> head_id, App\Support\SalaryCashLink), so it shows in Cash
 * Management's In history and the person's cash balance goes down by the
 * total (what the company owes them). A period with a cash entry can't be
 * deleted (agreed); older periods have neither and still can.
 */
class SalaryDetail extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'salary_details';

    protected $primaryKey = 'salary_id';

    protected $fillable = [
        'employee_id',
        'salary_component_id',
        'head_id',
        'cash_txn_id',
        'from_date',
        'to_date',
        'working_days',
        'leave_days',
        'per_day_salary',
        'total_salary',
        'added_by_admin_id',
    ];

    protected $casts = [
        'from_date' => 'date:Y-m-d',
        'to_date' => 'date:Y-m-d',
        'working_days' => 'integer',
        'leave_days' => 'integer',
        'per_day_salary' => 'integer',
        'total_salary' => 'decimal:2',
        'head_id' => 'integer',
        'cash_txn_id' => 'integer',
    ];

    public function head(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'head_id', 'user_id');
    }

    public function cashTxn(): BelongsTo
    {
        return $this->belongsTo(CashTxnDetail::class, 'cash_txn_id', 'txn_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'employee_id', 'user_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id', 'component_id');
    }

    public function addedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'added_by_admin_id');
    }
}
