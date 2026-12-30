<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A salary component (2026-12-10, the legacy Salary Components screen):
 * BONUS, MEDICAL, OT, BASIC SALARY, WASTAGE, ... Salary Details picks its
 * Salary Type from the active ones. The percentage is stored and shown
 * only; nothing calculates with it yet (agreed).
 */
class SalaryComponent extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'salary_components';

    protected $primaryKey = 'component_id';

    protected $fillable = [
        'component_name',
        'percentage',
        'is_active',
    ];

    protected $casts = [
        'percentage' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function salaryDetails(): HasMany
    {
        return $this->hasMany(SalaryDetail::class, 'salary_component_id', 'component_id');
    }
}
