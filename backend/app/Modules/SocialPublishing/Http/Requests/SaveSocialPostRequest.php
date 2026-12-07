<?php

namespace App\Modules\SocialPublishing\Http\Requests;

use App\Modules\SocialPublishing\Application\SocialPostService;
use App\Modules\SocialPublishing\Domain\Enums\PostType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape only; Instagram's rules (media per type, schedule) are SocialPostService's. */
class SaveSocialPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PostType::class)],
            'caption' => ['nullable', 'string', 'max:2200'],
            'crop' => ['nullable', Rule::in(['4:5', '1:1'])],
            'media' => ['present', 'array', 'max:10'],
            'media.*.kind' => ['required', Rule::in(['image', 'video'])],
            'media.*.source' => ['required', Rule::in(['cloudinary', 'local'])],
            'media.*.ref' => ['required', 'string', 'max:200'],
            'action' => ['required', Rule::in([
                SocialPostService::ACTION_DRAFT,
                SocialPostService::ACTION_SCHEDULE,
                SocialPostService::ACTION_PUBLISH_NOW,
            ])],
            'scheduled_at' => ['nullable', 'date', 'required_if:action,'.SocialPostService::ACTION_SCHEDULE],
        ];
    }
}
