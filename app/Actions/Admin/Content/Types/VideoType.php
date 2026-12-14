<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\ContentCollection;
use App\Enums\PublishState;
use App\Models\Video;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class VideoType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Videos;
    }

    public function auditKey(): string
    {
        return 'video';
    }

    public function query(): Builder
    {
        return Video::query()->with($this->relations());
    }

    public function relations(): array
    {
        return ['mediaAsset'];
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['title', 'description', 'category'],
            filters: [
                'status' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->where('status', (string) $value),
                    ['string', 'in:draft,published'],
                ),
                'category' => Filter::exact('category'),
            ],
            sorts: $this->sorts('sort_order', 'title'),
            defaultSort: 'sort_order',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            'title' => [...$this->required($existing), 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100', Rule::exists('video_categories', 'name')],
            'icon' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function name(Model $item): string
    {
        return (string) $item->getAttribute('title');
    }

    public function status(Model $item): string
    {
        /** @var Video $item */
        return $item->status->value;
    }

    public function publish(Model $item, array $options): void
    {
        /** @var Video $item */
        if ($item->media_asset_id === null) {
            throw new ConflictHttpException('Upload the video file before publishing.');
        }

        $item->status = PublishState::Published;

        if ($item->published_at === null) {
            $item->setAttribute('published_at', CarbonImmutable::now('UTC'));
        }
    }

    public function unpublish(Model $item): void
    {
        /** @var Video $item */
        $item->status = PublishState::Draft;
    }

    public function fields(Model $item): array
    {
        /** @var Video $item */
        return [
            'title' => $item->title,
            'category' => $item->category,
            'icon' => $item->icon,
            'description' => $item->description,
            'video_url' => $item->fileUrl(),
            'published_at' => $item->published_at?->toIso8601String(),
            'sort_order' => $item->sort_order,
        ];
    }
}
