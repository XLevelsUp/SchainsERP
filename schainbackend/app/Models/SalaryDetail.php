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
 */
class SalaryDetail extends Model
{
    protected $table = 'salary_details';

    protected $primaryKey = 'salary_id';

    protected $fillable = [
        'employee_id',
        'salary_component_id',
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
    ];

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
