<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('rebillable')) {
            $this->merge(['rebillable' => filter_var($this->input('rebillable'), FILTER_VALIDATE_BOOLEAN)]);
        }
        if ($this->input('scope') === 'general') {
            $this->merge(['charged_to' => 'agency', 'property_id' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(['general', 'property'])],
            'property_id' => ['nullable', 'required_if:scope,property', 'integer', Rule::exists('properties', 'id')],
            'category_id' => ['required', 'integer', Rule::exists('finance_expense_categories', 'id')->where('is_active', true)],
            'paid_by' => ['required', 'integer', Rule::exists('users', 'id')],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addDay()->toDateString()],
            'label' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'payment_method' => ['required', Rule::in(['cash', 'transfer', 'card', 'other'])],
            'funding_source' => ['required', Rule::in(['advance', 'personal', 'agency'])],
            'charged_to' => ['required', Rule::in(['agency', 'owner', 'tenant'])],
            'rebillable' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'receipt' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,heic'],
        ];
    }
}
