<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\ContentCollection;
use App\Models\Programme;
use App\Models\Testimonial;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Stories" are the existing testimonials.
 */
final class StoryType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Stories;
    }

    public function auditKey(): string
    {
        return 'story';
    }

    public function query(): Builder
    {
        return Testimonial::query()->with($this->relations());
    }

    public function relations(): array
    {
        return ['programme', 'mediaAsset'];
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['student_name', 'quote', 'programme_label'],
            filters: [
                'status' => $this->booleanStatusFilter('is_published'),
                'programme_id' => Filter::exact('programme_id'),
            ],
            sorts: $this->sorts('sort_order', 'student_name'),
            defaultSort: 'sort_order',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            'student_name' => [...$this->required($existing), 'string', 'max:255'],
            'quote' => [...$this->required($existing), 'string', 'max:2000'],
            'programme_id' => ['nullable', 'uuid', Rule::exists('programmes', 'id')->withoutTrashed()],
            'programme_label' => ['sometimes', 'required', 'string', 'max:150'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function prepare(array $data, ?Model $existing): array
    {
        if ($existing !== null) {
            return $data;
        }

        if (! isset($data['programme_label']) && isset($data['programme_id'])) {
            $data['programme_label'] = Programme::query()->whereKey($data['programme_id'])->value('short_name');
        }

        if (! isset($data['programme_label'])) {
            throw ValidationException::withMessages(['programme_label' => ['Choose a programme or enter a programme label.']]);
        }

        $data['is_published'] = false;

        return $data;
    }

    public function name(Model $item): string
    {
        return (string) $item->getAttribute('student_name');
    }

    public function status(Model $item): string
    {
        return $item->getAttribute('is_published') ? 'published' : 'draft';
    }

    public function publish(Model $item, array $options): void
    {
        $item->setAttribute('is_published', true);
    }

    public function unpublish(Model $item): void
    {
        $item->setAttribute('is_published', false);
    }

    public function fields(Model $item): array
    {
        /** @var Testimonial $item */
        return [
            'student_name' => $item->student_name,
            'quote' => $item->quote,
            'programme_id' => $item->programme_id,
            'programme_slug' => $item->programme?->slug,
            'programme_label' => $item->programme_label,
            'photo_url' => $item->photoUrl(),
            'sort_order' => $item->sort_order,
        ];
    }
}
