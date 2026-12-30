<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'roles';

    public $timestamps = false;

    protected $fillable = [
        'role',
        'added_at',
        'touch',
        'is_active',
        // Cash Management actions its users can take (2026-12-19, App\Support\CashActions).
        // Null = the role's starting values.
        'cash_actions',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'cash_actions' => 'array',
    ];

    // What the role allows now: its saved list, or its starting values.
    protected $appends = ['allowed_cash_actions'];

    public function getAllowedCashActionsAttribute(): array
    {
        return \App\Support\CashActions::forRole($this);
    }
}
