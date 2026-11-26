<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\ContentCollection;
use App\Models\Faq;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class FaqType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Faqs;
    }

    public function auditKey(): string
    {
        return 'faq';
    }

    public function query(): Builder
    {
        return Faq::query();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['question', 'answer'],
            filters: ['status' => $this->booleanStatusFilter('is_published')],
            sorts: $this->sorts('sort_order', 'question'),
            defaultSort: 'sort_order',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            'question' => [...$this->required($existing), 'string', 'max:255'],
            'answer' => [...$this->required($existing), 'string', 'max:5000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function prepare(array $data, ?Model $existing): array
    {
        // The column defaults to published, so a new FAQ must say otherwise.
        return $existing === null ? [...$data, 'is_published' => false] : $data;
    }

    public function name(Model $item): string
    {
        return Str::limit((string) $item->getAttribute('question'), 80);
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
        return [
            'question' => $item->getAttribute('question'),
            'answer' => $item->getAttribute('answer'),
            'sort_order' => $item->getAttribute('sort_order'),
        ];
    }
}
