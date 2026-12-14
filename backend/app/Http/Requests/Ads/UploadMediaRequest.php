<?php

namespace App\Http\Requests\Ads;

use Illuminate\Validation\Rule;

/**
 * POST /api/ads/{ad}/media — a file and its type. Limits and formats are checked in AdMediaService.
 */
class UploadMediaRequest extends OwnedAdRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => 'required|file',
            'type' => ['required', Rule::in(['image', 'video'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('No file was sent.'),
            'file.file'     => __('The file was not uploaded correctly.'),
            'file.uploaded' => __('The file was not uploaded — it is probably too large.'),
        ];
    }
}
