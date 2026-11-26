<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\BlogPostStatus;
use App\Enums\ContentCollection;
use App\Models\BlogPost;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BlogType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Blog;
    }

    public function auditKey(): string
    {
        return 'blog';
    }

    public function query(): Builder
    {
        return BlogPost::query()->with($this->relations());
    }

    public function relations(): array
    {
        return ['category', 'mediaAsset'];
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['title', 'excerpt', 'slug', 'author_name'],
            filters: [
                'status' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->where('status', (string) $value),
                    ['string', 'in:draft,scheduled,published'],
                ),
                'category_id' => Filter::exact('category_id'),
            ],
            sorts: $this->sorts('title', 'published_at'),
            defaultSort: '-created_at',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            'title' => [...$this->required($existing), 'string', 'max:255'],
            // `categories` is a public route, so it cannot be an article address.
            'slug' => ['sometimes', 'required', 'string', 'max:160', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'not_in:categories', Rule::unique('blog_posts', 'slug')->ignore($existing?->getKey())],
            'excerpt' => [...$this->required($existing), 'string', 'max:2000'],
            'category_id' => [...$this->required($existing), 'uuid', Rule::exists('blog_categories', 'id')->withoutTrashed()],
            'body' => [...$this->required($existing), 'array', 'min:1', 'max:200'],
            'body.*' => ['array:type,text,items'],
            'body.*.type' => ['required', 'in:paragraph,heading,list'],
            'body.*.text' => ['required_if:body.*.type,paragraph,heading', 'string', 'max:10000'],
            'body.*.items' => ['required_if:body.*.type,list', 'array', 'min:1', 'max:100'],
            'body.*.items.*' => ['required', 'string', 'max:2000'],
            'cover_icon' => ['nullable', 'string', 'max:60'],
            'author_name' => ['sometimes', 'required', 'string', 'max:150'],
        ];
    }

    public function prepare(array $data, ?Model $existing): array
    {
        if ($existing instanceof BlogPost) {
            if (isset($data['slug']) && $data['slug'] !== $existing->slug && $existing->status !== BlogPostStatus::Draft) {
                throw ValidationException::withMessages(['slug' => ['The address of a published article cannot change. Unpublish it first.']]);
            }

            return $data;
        }

        $data['slug'] ??= $this->freeSlug((string) $data['title']);
        $data['author_name'] ??= 'TFN Academy Editorial';
        $data['status'] = BlogPostStatus::Draft;

        return $data;
    }

    public function name(Model $item): string
    {
        return (string) $item->getAttribute('title');
    }

    public function status(Model $item): string
    {
        /** @var BlogPost $item */
        return $item->status->value;
    }

    public function publish(Model $item, array $options): void
    {
        /** @var BlogPost $item */
        $now = CarbonImmutable::now('UTC');
        $requested = isset($options['published_at']) ? CarbonImmutable::parse((string) $options['published_at'])->utc() : null;

        // Publishing again without a date keeps the original publication date.
        $date = $requested ?? ($item->published_at !== null && $item->published_at->lte($now) ? $item->published_at : $now);

        $item->setAttribute('published_at', $date);
        $item->status = $date->gt($now) ? BlogPostStatus::Scheduled : BlogPostStatus::Published;
    }

    public function unpublish(Model $item): void
    {
        /** @var BlogPost $item */
        $item->status = BlogPostStatus::Draft;
    }

    public function fields(Model $item): array
    {
        /** @var BlogPost $item */
        return [
            'slug' => $item->slug,
            'title' => $item->title,
            'excerpt' => $item->excerpt,
            'category_id' => $item->category_id,
            'category' => $item->category !== null ? ['id' => $item->category->id, 'name' => $item->category->name, 'slug' => $item->category->slug] : null,
            'body' => $item->body,
            'cover_icon' => $item->cover_icon,
            'cover_url' => $item->coverUrl(),
            'author_name' => $item->author_name,
            'read_time' => $item->read_time,
            'published_at' => $item->published_at?->toIso8601String(),
        ];
    }

    private function freeSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 150, '') ?: 'article';
        $slug = $base;

        for ($i = 2; $slug === 'categories' || BlogPost::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
