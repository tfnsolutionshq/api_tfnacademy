<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\CareerRoleStatus;
use App\Enums\ContentCollection;
use App\Models\CareerRole;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The existing table has open/closed: Published is `open`, Draft is `closed`.
 */
final class CareerType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Careers;
    }

    public function auditKey(): string
    {
        return 'careers';
    }

    public function query(): Builder
    {
        return CareerRole::query();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['title', 'code', 'department', 'summary'],
            filters: [
                'status' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => $query->where(
                        'status',
                        $value === 'published' ? CareerRoleStatus::Open->value : CareerRoleStatus::Closed->value,
                    ),
                    ['string', 'in:draft,published'],
                ),
                'department' => Filter::exact('department'),
                'employment_type' => Filter::exact('employment_type'),
            ],
            sorts: $this->sorts('sort_order', 'title', 'department'),
            defaultSort: 'sort_order',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            // Applications reference the code, so it is fixed once created. `general` means "no specific role".
            'code' => $existing === null
                ? ['sometimes', 'required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/', 'not_in:general', Rule::unique('career_roles', 'code')]
                : ['prohibited'],
            'title' => [...$this->required($existing), 'string', 'max:255'],
            'department' => [...$this->required($existing), 'string', 'max:100'],
            'employment_type' => [...$this->required($existing), 'string', 'max:50'],
            'location' => [...$this->required($existing), 'string', 'max:150'],
            'summary' => [...$this->required($existing), 'string', 'max:3000'],
            'responsibilities' => [...$this->required($existing), 'array', 'min:1', 'max:30'],
            'responsibilities.*' => ['required', 'string', 'max:500'],
            'requirements' => [...$this->required($existing), 'array', 'min:1', 'max:30'],
            'requirements.*' => ['required', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function prepare(array $data, ?Model $existing): array
    {
        if ($existing !== null) {
            return $data;
        }

        if (! isset($data['code'])) {
            $base = Str::limit(Str::slug((string) $data['title']), 40, '') ?: 'role';
            $code = $base;

            for ($i = 2; $code === 'general' || CareerRole::withTrashed()->where('code', $code)->exists(); $i++) {
                $code = "{$base}-{$i}";
            }

            $data['code'] = $code;
        }

        $data['status'] = CareerRoleStatus::Closed;

        return $data;
    }

    public function name(Model $item): string
    {
        return (string) $item->getAttribute('title');
    }

    public function status(Model $item): string
    {
        /** @var CareerRole $item */
        return $item->status === CareerRoleStatus::Open ? 'published' : 'draft';
    }

    public function publish(Model $item, array $options): void
    {
        $item->setAttribute('status', CareerRoleStatus::Open);
    }

    public function unpublish(Model $item): void
    {
        $item->setAttribute('status', CareerRoleStatus::Closed);
    }

    public function fields(Model $item): array
    {
        /** @var CareerRole $item */
        return [
            'code' => $item->code,
            'title' => $item->title,
            'department' => $item->department,
            'employment_type' => $item->employment_type,
            'location' => $item->location,
            'summary' => $item->summary,
            'responsibilities' => $item->responsibilities,
            'requirements' => $item->requirements,
            'sort_order' => $item->sort_order,
        ];
    }
}
