<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOwnerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'owner_contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')],
            'type' => ['required', Rule::in(['payout', 'owner_refund'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', Rule::in(['cash', 'transfer', 'card', 'other'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
