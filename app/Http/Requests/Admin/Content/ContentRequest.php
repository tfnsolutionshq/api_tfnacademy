<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Content;

use App\Actions\Admin\Content\Types\ContentType;
use App\Enums\ContentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create/update validation for any content collection; the rules come from the collection's type.
 */
class ContentRequest extends FormRequest
{
    private ?Model $item = null;

    public function authorize(): bool
    {
        return true;
    }

    public function type(): ContentType
    {
        return ContentType::for(ContentCollection::from((string) $this->route('collection')));
    }

    /**
     * The record being edited, or null on create.
     */
    public function item(): ?Model
    {
        $id = $this->route($this->type()->collection()->parameter());

        return $id === null ? null : ($this->item ??= $this->type()->query()->findOrFail((string) $id));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->type()->rules($this->item());
    }
}
