<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Learning;

use App\Enums\ItemType;
use App\Rules\HttpUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (`type` required) or update (`type` cannot change). What each type needs is checked by the action against the
 * merged item.
 */
class SaveItemRequest extends FormRequest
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
        $creating = $this->isMethod('POST');
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'type' => $creating ? ['required', Rule::enum(ItemType::class)] : ['prohibited'],
            'title' => [$presence, 'string', 'max:191'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'is_published' => ['sometimes', 'boolean'],
            'media_asset_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('media_assets', 'id')->whereNull('deleted_at')],
            'external_url' => ['sometimes', 'nullable', 'string', new HttpUrl, 'starts_with:https://'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'max_score' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'class_session_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('class_sessions', 'id')],
        ];
    }
}
