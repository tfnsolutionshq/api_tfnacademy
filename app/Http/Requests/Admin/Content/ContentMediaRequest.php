<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Enums\ContentCollection;
use Illuminate\Foundation\Http\FormRequest;

class ContentMediaRequest extends FormRequest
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
        $video = ContentCollection::from((string) $this->route('collection'))->mediaKind() === 'video';
        $types = $video ? 'video/mp4,video/webm,video/quicktime' : 'image/jpeg,image/png,image/webp';
        $maxKb = (int) config('tfn.uploads.max_kb.'.($video ? 'video' : 'image'), 5120);

        return [
            'file' => ['required', 'file', "mimetypes:{$types}", "max:{$maxKb}"],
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
            'file.mimetypes' => 'This file type is not allowed here.',
        ];
    }
}
