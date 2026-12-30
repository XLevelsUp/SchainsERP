<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashTxnDetail extends Model
{
    use \App\Models\Concerns\BelongsToCompany;

    use HasFactory;

    protected $table = 'cash_txn_details';

    protected $primaryKey = 'txn_id';

    protected $fillable = [
        'type',
        'sender_id',
        'recipient_id',
        'category_id',
        'amount',
        'balance_after_txn',
        'sender_opening_cash',
        'sender_opening_rtgs',
        'recipient_opening_cash',
        'recipient_opening_rtgs',
        'sender_closing_cash',
        'sender_closing_rtgs',
        'recipient_closing_cash',
        'recipient_closing_rtgs',
        'payment_method',
        'bank_account_id',
        'remarks',
        'added_by',
        'cash_to_gold_id',
        'remainder',
        'remainder_at',
        'is_hide',
        'bank_entry_date',
        // false = the entry only records the amount; no balance moved (2026-12-19).
        'amnt_transfer_from_head',
    ];

    protected $casts = [
        'txn_id' => 'integer',
        'sender_id' => 'integer',
        'recipient_id' => 'integer',
        'category_id' => 'integer',
        'amount' => 'decimal:2',
        'balance_after_txn' => 'decimal:2',
        'sender_opening_cash' => 'decimal:2',
        'sender_opening_rtgs' => 'decimal:2',
        'recipient_opening_cash' => 'decimal:2',
        'recipient_opening_rtgs' => 'decimal:2',
        'sender_closing_cash' => 'decimal:2',
        'sender_closing_rtgs' => 'decimal:2',
        'recipient_closing_cash' => 'decimal:2',
        'recipient_closing_rtgs' => 'decimal:2',
        'bank_account_id' => 'integer',
        'added_by' => 'integer',
        'cash_to_gold_id' => 'integer',
        'amnt_transfer_from_head' => 'boolean',
    ];

    /** True when the entry only records its amount: no balance moved (2026-12-19). */
    public function isRecordOnly(): bool
    {
        // A row read before the column existed (or a partial select) moved balances.
        return $this->amnt_transfer_from_head === false;
    }

    /**
     * The opening/closing snapshots are each party's balance at the time.
     * A non-head only receives their own side (App\Support\BalanceVisibility).
     */
    public function toArray()
    {
        $data = parent::toArray();

        $hide = function (string $side) use (&$data) {
            foreach (['opening_cash', 'opening_rtgs', 'closing_cash', 'closing_rtgs'] as $suffix) {
                unset($data["{$side}_{$suffix}"]);
            }
        };

        $seeSender = \App\Support\BalanceVisibility::canSeeBalancesOf($this->sender_id);
        $seeRecipient = \App\Support\BalanceVisibility::canSeeBalancesOf($this->recipient_id);

        if (!$seeSender) {
            $hide('sender');
        }
        if (!$seeRecipient) {
            $hide('recipient');
        }
        if (!$seeSender || !$seeRecipient) {
            unset($data['balance_after_txn']);
        }

        return $data;
    }

    public function givenByUser(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'sender_id', 'user_id');
    }

    public function givenToUser(): BelongsTo
    {
        return $this->belongsTo(UserDetail::class, 'recipient_id', 'user_id');
    }

    public function bank(): BelongsTo
    {
        return $this->belongsTo(BankDetail::class, 'bank_account_id', 'bank_id');
    }

    protected static function booted()
    {
        $flushCache = function ($txn) {
            if ($txn->sender_id && $txn->recipient_id) {
                if (Cache::supportsTags()) {
                    Cache::tags(["cash_history_{$txn->sender_id}_{$txn->recipient_id}"])->flush();
                    Cache::tags(["cash_history_{$txn->recipient_id}_{$txn->sender_id}"])->flush();
                    // The head-only lists (no user picked) are tagged with an empty user.
                    Cache::tags(["cash_history_{$txn->sender_id}_"])->flush();
                    Cache::tags(["cash_history_{$txn->recipient_id}_"])->flush();
                }
            }
        };

        static::created($flushCache);
        static::updated($flushCache);
        static::deleted($flushCache);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashCategory::class, 'category_id', 'category_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(CashTxnImage::class, 'cash_txn_id', 'txn_id');
    }

    public function cashToGold(): BelongsTo
    {
        return $this->belongsTo(CashToGold::class, 'cash_to_gold_id', 'cash_to_gold_id');
    }
}