<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use App\Rules\NairaAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebsiteSettingsRequest extends FormRequest
{
    use ConvertsNairaToKobo;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'show_price' => ['sometimes', 'required', 'boolean'],
            'price_override' => ['sometimes', 'nullable', new NairaAmount(minNaira: 1)],
            'is_featured' => ['sometimes', 'required', 'boolean'],
            'syllabus_file_id' => [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('media_assets', 'id')->where('mime_type', 'application/pdf')->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['syllabus_file_id.exists' => 'Upload the syllabus as a PDF file first.'];
    }

    /**
     * Validated settings mapped to programme columns.
     *
     * @return array<string, mixed>
     */
    public function attributesForProgramme(): array
    {
        $data = $this->withKobo(['price_override' => 'price_override_kobo']);

        if (array_key_exists('syllabus_file_id', $data)) {
            $data['syllabus_media_asset_id'] = $data['syllabus_file_id'];
            unset($data['syllabus_file_id']);
        }

        return $data;
    }
}
