<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashTransactionReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Format Name (Sender => Recipient)
        // Retailers have role 'PURCHASE' — append username in brackets when present.
        // We check via the eager-loaded role relationship (role->role) to avoid hardcoding any integer IDs.
        $senderName = $this->givenByUser->name ?? '-';
        if (optional($this->givenByUser->role)->role === 'PURCHASE' && !empty($this->givenByUser->user_name)) {
            $senderName .= '(' . $this->givenByUser->user_name . ')';
        }

        $recipientName = $this->givenToUser->name ?? '-';
        if (optional($this->givenToUser->role)->role === 'PURCHASE' && !empty($this->givenToUser->user_name)) {
            $recipientName .= '(' . $this->givenToUser->user_name . ')';
        }

        $name = $senderName . ' => ' . $recipientName;

        // Source Type mapping
        $sourceType = $this->payment_method ?? 'CASH';
        if ($this->payment_method === 'BANK' && $this->bank) {
            $sourceType .= ' (' . $this->bank->account_name . ')';
        }

        // Remarks logic (Hide status)
        $remarks = $this->remarks;
        if ($this->is_hide) {
            $remarks = "(HIDE) " . $remarks;
        }

        // Dynamic Type formatting (Live vs Journal for Gold)
        $typeLabel = $this->type;
        if ($this->type === 'SALE_GOLD' && $this->cashToGold) {
            $typeLabel = $this->cashToGold->is_live ? 'SALE GOLD LIVE' : 'SALE GOLD JOURNAL';
        } elseif ($this->type === 'PURCHASE_GOLD' && $this->cashToGold) {
            $typeLabel = $this->cashToGold->is_live ? 'PURCHASE GOLD LIVE' : 'PURCHASE GOLD JOURNAL';
        }

        // Balance Determination
        // In the new schema, we store explicit opening/closing for both sender and recipient.
        // For the report, we typically show the Recipient's opening/closing for IN transactions, 
        // and Sender's for OUT transactions, representing the Cash Account.
        $openingBalance = 0;
        $closingBalance = 0;

        if (in_array($this->type, ['INCOME', 'SALE_GOLD', 'CASH_TO_GOLD'])) {
            // Money is coming IN to recipient
            $balanceOwnerId = $this->recipient_id;
            $openingBalance = $this->recipient_opening_cash + $this->recipient_opening_rtgs;
            $closingBalance = $this->recipient_closing_cash + $this->recipient_closing_rtgs;
        } else {
            // Money is going OUT from sender (EXPENSE, PURCHASE_GOLD, GOLD_TO_CASH, and
            // AUTO_ENTRY: the head's own petty expense, only its cash moves)
            $balanceOwnerId = $this->sender_id;
            $openingBalance = $this->sender_opening_cash + $this->sender_opening_rtgs;
            $closingBalance = $this->sender_closing_cash + $this->sender_closing_rtgs;
        }

        // Only heads see another user's balance (App\Support\BalanceVisibility).
        $showBalance = \App\Support\BalanceVisibility::canSeeBalancesOf($balanceOwnerId);

        return [
            'id'              => $this->txn_id,
            'date'            => $this->created_at ? $this->created_at->format('d-M-Y h:i A') : '-',
            'bank_entry_date' => $this->bank_entry_date ? date('d-M-Y', strtotime($this->bank_entry_date)) : '-',
            'name'            => $name,
            'category_name'   => $this->category->category_name ?? '-',
            'type_label'      => $typeLabel,
            'source_type'     => $sourceType,
            'opening_balance' => $showBalance ? round($openingBalance, 2) : null,
            'amount'          => round($this->amount, 2),
            'closing_balance' => $showBalance ? round($closingBalance, 2) : null,
            'remarks'         => $remarks
        ];
    }
}
