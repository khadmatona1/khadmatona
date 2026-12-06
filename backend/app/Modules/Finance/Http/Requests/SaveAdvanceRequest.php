<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['advance', 'return', 'reimbursement'])],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'counterparty_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', Rule::in(['cash', 'transfer', 'card', 'other'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
