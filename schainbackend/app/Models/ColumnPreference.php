<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One account's column setup for one listing table. */
class ColumnPreference extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'column_preferences';

    protected $fillable = [
        'user_id',
        'admin_id',
        'table_key',
        'hidden_columns',
        'column_order',
    ];

    protected $casts = [
        'hidden_columns' => 'array',
        'column_order' => 'array',
    ];
}
