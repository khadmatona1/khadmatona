<?php

namespace App\Modules\Storefront\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $brand = (string) $this->input('brand');
        $packs = array_keys((array) config("storefront.brands.{$brand}.packs", []));

        return [
            'brand' => ['required', 'string', Rule::in(array_keys(config('storefront.brands')))],
            'pack' => ['required', 'string', Rule::in($packs)],
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\s*(\+|00)?[\d\s.\-]{9,16}\s*$/'],
            'city' => ['required', 'string', 'min:2', 'max:60'],
            'address' => ['nullable', 'string', 'max:200'],
            'event_id' => ['nullable', 'string', 'max:64'],
            'event_source_url' => ['nullable', 'string', 'max:1000'],
            'fbp' => ['nullable', 'string', 'max:200'],
            'fbc' => ['nullable', 'string', 'max:500'],
            'fbclid' => ['nullable', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:200'],
            'utm_medium' => ['nullable', 'string', 'max:200'],
            'utm_campaign' => ['nullable', 'string', 'max:200'],
            'utm_content' => ['nullable', 'string', 'max:200'],
            'utm_term' => ['nullable', 'string', 'max:200'],
        ];
    }
}
