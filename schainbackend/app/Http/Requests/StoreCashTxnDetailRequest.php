<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCashTxnDetailRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation by mapping legacy field names.
     */
    protected function prepareForValidation(): void
    {
        $senderId = $this->input('sender_id') ?? $this->input('given_by');
        $recipientId = $this->input('recipient_id') ?? $this->input('given_to');
        
        $transferToHead = filter_var($this->input('amnt_transfer_to_head'), FILTER_VALIDATE_BOOLEAN);
        $headId = $this->input('head_id');
        
        if ($transferToHead && $headId) {
            // If it's an Expense (OUT), the Head pays (Sender)
            if ($this->is('*out')) {
                $senderId = $headId;
            } 
            // If it's an Income (IN), the Head receives (Recipient)
            else if ($this->is('*in')) {
                $recipientId = $headId;
            }
        }

        $merge = [
            'sender_id' => $senderId,
            'recipient_id' => $recipientId,
            'payment_method' => $this->input('payment_method') ?? $this->input('souce_type'),
            'bank_account_id' => $this->input('bank_account_id') ?? $this->input('bank_id'),
        ];

        // Pay's "Amount Transfer From Head" = No (2026-12-19): the entry only
        // records the amount, so it has no amount source (the modal hides
        // Source Type). Stored as cash on hand, no bank.
        if ($this->recordOnly()) {
            $merge['payment_method'] = 'CASH_ON_HAND';
            $merge['bank_account_id'] = null;
        }

        $this->merge($merge);
    }

    /** "Amount Transfer From Head" switched to No. */
    public function recordOnly(): bool
    {
        return $this->has('amnt_transfer_from_head')
            && filter_var($this->input('amnt_transfer_from_head'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === false;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'sender_id' => 'required|integer|exists:user_details,user_id',
            'recipient_id' => 'required|integer|exists:user_details,user_id|different:sender_id',
            'category_id' => 'nullable|integer',
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'regex:/^\d+(\.\d{1,2})?$/', // max 2 decimal places for cash
            ],
            'payment_method' => 'required|string|in:CASH_ON_HAND,BANK',
            'bank_account_id' => 'nullable|integer|required_if:payment_method,BANK|exists:bank_details,bank_id',
            'remarks' => 'nullable|string|max:5000',
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            
            // Legacy Yii2 Yes/No Toggle Support
            'amnt_transfer_to_head' => 'nullable|boolean',
            'head_id' => 'nullable|integer|exists:user_details,user_id',

            // Pay's "Amount Transfer From Head" (2026-12-19); Pay only for now.
            'amnt_transfer_from_head' => $this->is('*out') ? 'sometimes|boolean' : 'prohibited',

            // Saved on the entry and also as a note in the signed-in user's
            // Reminders (2026-12-19). remainder_at is a date.
            'remainder' => 'nullable|string|max:255',
            'remainder_at' => 'nullable|date',
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'amount.regex' => 'The cash transaction amount must be a numeric value with at most two decimal places.',
            'bank_account_id.required_if' => 'The bank account field is required when payment method is BANK.',
            'recipient_id.different' => 'The recipient cannot be the same user as the sender.',
        ];
    }
}
