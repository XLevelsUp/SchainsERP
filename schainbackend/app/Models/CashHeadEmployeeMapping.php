<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CashHeadEmployeeMapping extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'cash_head_employee_mappings';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'head_id',
        'employee_id',
        'added_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'head_id' => 'integer',
        'employee_id' => 'integer',
        'added_at' => 'datetime',
    ];
}