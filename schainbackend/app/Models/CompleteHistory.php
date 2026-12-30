<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One completed stretch of a user's stock ledger (2026-12-02). See the
 * create_complete_history_table migration; read by the Completed History
 * Report. Nothing writes these yet (the Complete action isn't built).
 */
class CompleteHistory extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    protected $table = 'complete_history';

    protected $primaryKey = 'complete_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'from_stock_id',
        'to_stock_id',
        'closing_grams',
        'closing_purity',
        'rate',
        'hallmark',
        'amount',
        'added_by',
        'added_at',
    ];

    protected $casts = [
        'added_at' => 'datetime',
    ];
}
