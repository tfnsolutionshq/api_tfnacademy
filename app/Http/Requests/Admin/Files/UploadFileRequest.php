<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Files;

use App\Models\DataExport;
use Illuminate\Foundation\Http\FormRequest;

class UploadFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Transport-level ceiling = the largest per-kind limit; per-kind limits are enforced by FileUploadService.
        $ceiling = max((array) config('tfn.uploads.max_kb', [5120]));

        return [
            'file' => ['required', 'file', "max:{$ceiling}"],
            'collection' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', 'not_in:'.DataExport::COLLECTION],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Choose a file to upload.',
            'collection.regex' => 'Use lowercase letters, numbers, hyphens and underscores only.',
        ];
    }
}
