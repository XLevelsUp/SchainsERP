<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salary paid to a salary person (2026-12-10, the legacy Salary Given
 * Details screen). source CASH: written by a Cash Out to a salary person,
 * linked to its cash entry and kept in step when that entry is edited
 * (App\Support\SalaryGivenSync). source MANUAL: recorded by the admin; no
 * cash moves. No edit or delete, as in the legacy screen.
 */
class SalaryGiven extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    public const SOURCE_CASH = 'CASH';
    public const SOURCE_MANUAL = 'MANUAL';

    protected $table = 'salary_given_details';

    protected $primaryKey = 'given_id';

    protected $fillable = [
        'employee_id',
        'given_date',
        'amount',
        'remarks',
        'source',
        'cash_txn_id',
        'added_by_user_id',
        'added_by_admin_id',
    ];

    protected $casts = [
        'given_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'employee_id', 'user_id');
    }

    public function addedByUser(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'added_by_user_id', 'user_id');
    }

    public function addedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'added_by_admin_id');
    }
}
