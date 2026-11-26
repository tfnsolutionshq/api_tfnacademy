<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\ContentCollection;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What differs between content collections: fields, rules, list options and how Draft/Published
 * maps onto each existing table.
 */
abstract class ContentType
{
    public static function for(ContentCollection $collection): self
    {
        return match ($collection) {
            ContentCollection::Blog => new BlogType,
            ContentCollection::Stories => new StoryType,
            ContentCollection::Talent => new TalentType,
            ContentCollection::Careers => new CareerType,
            ContentCollection::Faqs => new FaqType,
            ContentCollection::Videos => new VideoType,
        };
    }

    abstract public function collection(): ContentCollection;

    /**
     * Prefix of audit actions, e.g. `blog` in `blog.published`.
     */
    abstract public function auditKey(): string;

    /**
     * @return Builder<covariant Model>
     */
    abstract public function query(): Builder;

    /**
     * @return list<string>
     */
    public function relations(): array
    {
        return [];
    }

    abstract public function definition(): ListDefinition;

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(?Model $existing): array;

    /**
     * Fills defaults and refuses changes that are not allowed. Runs inside the save transaction.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepare(array $data, ?Model $existing): array
    {
        return $data;
    }

    /**
     * Human name used in the activity feed.
     */
    abstract public function name(Model $item): string;

    /**
     * `draft` or `published` (blog also `scheduled`).
     */
    abstract public function status(Model $item): string;

    /**
     * Sets the published state on the model without saving.
     *
     * @param  array<string, mixed>  $options
     */
    abstract public function publish(Model $item, array $options): void;

    abstract public function unpublish(Model $item): void;

    /**
     * Last step before deletion.
     */
    public function beforeDelete(Model $item): void {}

    /**
     * Collection-specific response fields.
     *
     * @return array<string, mixed>
     */
    abstract public function fields(Model $item): array;

    /**
     * `sometimes` on update so partial edits work; the field still cannot be blanked.
     *
     * @return list<string>
     */
    protected function required(?Model $existing): array
    {
        return $existing === null ? ['required'] : ['sometimes', 'required'];
    }

    protected function booleanStatusFilter(string $column): Filter
    {
        return Filter::custom(
            static fn (Builder $query, mixed $value): Builder => $query->where($query->qualifyColumn($column), $value === 'published'),
            ['string', 'in:draft,published'],
        );
    }

    /**
     * @return array<string, string>
     */
    protected function sorts(string ...$columns): array
    {
        $all = [...array_values($columns), 'created_at', 'updated_at'];

        return array_combine($all, $all);
    }
}
