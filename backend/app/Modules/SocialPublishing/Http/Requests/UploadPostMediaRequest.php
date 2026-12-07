<?php

namespace App\Modules\SocialPublishing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The no-Cloudinary fallback (local dev): the file comes through the API. */
class UploadPostMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // mimetypes checks the detected type (magic bytes), not the extension.
            'file' => ['required', 'file', 'max:20480', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/quicktime'],
        ];
    }
}
