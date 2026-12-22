<?php

namespace App\Modules\Rental\Http\Requests;

use App\Modules\Rental\Application\StayContractService;
use App\Modules\Rental\Domain\Models\StayContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The guest form's fields are those of the individual lodging form (decree 2-15-865, annex 1). */
class SignStayContractRequest extends FormRequest
{
    private ?StayContract $contract = null;

    public function authorize(): bool
    {
        return true;
    }

    public function contract(): StayContract
    {
        return $this->contract ??= app(StayContractService::class)->find((string) $this->route('token'));
    }

    private function asksIdentity(): bool
    {
        return app(StayContractService::class)->asksIdentity();
    }

    public function rules(): array
    {
        $contract = $this->contract();
        $others = max(0, $contract->reservation->guests_count - 1);
        $asksCopy = $this->asksIdentity() && ! $contract->isRegistration();
        $photo = ['file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:15360'];

        return [
            ...$this->person(),
            // The signer is party to a contract: an adult.
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:-18 years', 'after:1900-01-01'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'children_count' => ['required', 'integer', 'min:0', 'max:'.$others],
            'occupants' => ['nullable', 'array', 'max:'.max(0, $others - (int) $this->input('children_count'))],
            ...collect($this->person())->mapWithKeys(fn (array $rules, string $field) => ['occupants.*.'.$field => $rules])->all(),
            'estimated_arrival_time' => ['nullable', 'date_format:H:i'],
            'identity_document' => $asksCopy ? ['required', ...$photo] : ['prohibited'],
            'identity_document_back' => $asksCopy ? ['nullable', ...$photo] : ['prohibited'],
            'signature' => ['required', 'string', 'max:2000000', 'regex:/^data:image\/png;base64,/'],
            'accept_terms' => ['accepted'],
            'accept_privacy' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'birth_date.before_or_equal' => __('stay_contract.adult_only'),
            'occupants.max' => __('stay_contract.too_many_guests'),
            'children_count.max' => __('stay_contract.too_many_guests'),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function person(): array
    {
        $asksIdentity = $this->asksIdentity();

        return [
            'full_name' => ['required', 'string', 'max:255'],
            'sex' => ['required', Rule::in(['M', 'F'])],
            'nationality' => ['required', 'string', 'max:100'],
            'residence_country' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'document_type' => $asksIdentity ? ['required', Rule::in(['cin', 'passport', 'residence_permit'])] : ['prohibited'],
            'identity_number' => $asksIdentity ? ['required', 'string', 'max:100'] : ['prohibited'],
        ];
    }
}
