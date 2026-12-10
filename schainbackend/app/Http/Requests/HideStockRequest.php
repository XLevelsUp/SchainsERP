<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HideStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // stock_ids: stock_details rows; stock_in_ids: Stock In / GMS In /
            // Numeric Wastage In entries (stock_in_details, 2026-12-10). At
            // least one of the two.
            'stock_ids' => 'required_without:stock_in_ids|array',
            'stock_ids.*' => 'required|integer|exists:stock_details,stock_id',
            'stock_in_ids' => 'required_without:stock_ids|array',
            'stock_in_ids.*' => 'required|integer|exists:stock_in_details,stock_in_detail_id',
        ];
    }
}
