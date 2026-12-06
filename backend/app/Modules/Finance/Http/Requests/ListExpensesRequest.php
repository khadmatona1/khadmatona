<?php

namespace App\Modules\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListExpensesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'scope' => ['nullable', Rule::in(['general', 'property'])],
            'category_id' => ['nullable', 'integer'],
            'paid_by' => ['nullable', 'integer'],
            'property_id' => ['nullable', 'integer'],
            'funding_source' => ['nullable', Rule::in(['advance', 'personal', 'agency'])],
            'charged_to' => ['nullable', Rule::in(['agency', 'owner', 'tenant'])],
            'status' => ['nullable', Rule::in(['pending', 'validated', 'rejected', 'to_rebill'])],
            'sort' => ['nullable', Rule::in(['paid_on', '-paid_on', 'amount', '-amount', 'reference', '-reference'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:5000'],
        ];
    }
}
