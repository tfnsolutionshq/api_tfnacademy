<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content\Types;

use App\Enums\ContentCollection;
use App\Enums\TalentAvailability;
use App\Models\TalentProfile;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Consent is `consent_given_at`: the same field the linked student toggles. It is never writable here.
 */
final class TalentType extends ContentType
{
    public function collection(): ContentCollection
    {
        return ContentCollection::Talent;
    }

    public function auditKey(): string
    {
        return 'talent';
    }

    public function query(): Builder
    {
        return TalentProfile::query()->with($this->relations());
    }

    public function relations(): array
    {
        return ['programme', 'user', 'mediaAsset'];
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['name', 'role_title', 'code'],
            filters: [
                'status' => $this->booleanStatusFilter('is_published'),
                'programme_id' => Filter::exact('programme_id'),
                'availability' => Filter::exact('availability'),
                'consent' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->whereNotNull('consent_given_at')
                        : $query->whereNull('consent_given_at'),
                    Filter::BOOLEAN_RULES,
                ),
            ],
            sorts: $this->sorts('sort_order', 'name'),
            defaultSort: 'sort_order',
        );
    }

    public function rules(?Model $existing): array
    {
        return [
            'name' => [...$this->required($existing), 'string', 'max:255'],
            'programme_id' => [...$this->required($existing), 'uuid', Rule::exists('programmes', 'id')->withoutTrashed()],
            'role_title' => [...$this->required($existing), 'string', 'max:255'],
            'skills' => [...$this->required($existing), 'array', 'min:1', 'max:30'],
            'skills.*' => ['required', 'string', 'max:60'],
            'availability' => [...$this->required($existing), Rule::enum(TalentAvailability::class)],
            'bio' => [...$this->required($existing), 'string', 'max:3000'],
            'signature_project' => [...$this->required($existing), 'string', 'max:3000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'user_id' => ['nullable', 'uuid', Rule::unique('talent_profiles', 'user_id')->ignore($existing?->getKey())],
        ];
    }

    public function prepare(array $data, ?Model $existing): array
    {
        $linked = $existing?->getAttribute('user_id');

        // A link is permanent: otherwise staff could unlink a student and record consent on their behalf.
        if ($linked !== null && array_key_exists('user_id', $data) && $data['user_id'] !== $linked) {
            throw new ConflictHttpException('This profile is linked to a student account and the link cannot be changed.');
        }

        if (isset($data['user_id']) && ! User::query()->students()->whereKey($data['user_id'])->exists()) {
            throw ValidationException::withMessages(['user_id' => ['Choose a student account.']]);
        }

        if ($existing === null) {
            $data['code'] = $this->freeCode();
            $data['is_published'] = false;
        }

        return $data;
    }

    public function name(Model $item): string
    {
        return (string) $item->getAttribute('name');
    }

    public function status(Model $item): string
    {
        return $item->getAttribute('is_published') ? 'published' : 'draft';
    }

    public function publish(Model $item, array $options): void
    {
        // Checked here, not only in a policy: super-admin bypasses policies but not consent.
        if ($item->getAttribute('consent_given_at') === null) {
            throw new ConflictHttpException('This profile cannot be published without the graduate\'s consent.');
        }

        $item->setAttribute('is_published', true);
    }

    public function unpublish(Model $item): void
    {
        $item->setAttribute('is_published', false);
    }

    public function beforeDelete(Model $item): void
    {
        // Frees the student to be linked to a replacement profile.
        $item->setAttribute('user_id', null);
        $item->setAttribute('is_published', false);
        $item->save();
    }

    public function fields(Model $item): array
    {
        /** @var TalentProfile $item */
        return [
            'code' => $item->code,
            'name' => $item->name,
            'programme_id' => $item->programme_id,
            'programme' => $item->programme !== null ? ['slug' => $item->programme->slug, 'name' => $item->programme->name] : null,
            'role_title' => $item->role_title,
            'skills' => $item->skills,
            'availability' => $item->availability->value,
            'bio' => $item->bio,
            'signature_project' => $item->signature_project,
            'photo_url' => $item->photoUrl(),
            'sort_order' => $item->sort_order,
            'user_id' => $item->user_id,
            'user' => $item->user !== null ? ['id' => $item->user->id, 'name' => $item->user->name] : null,
            'consent' => $item->consent_given_at !== null,
            'consent_given_at' => $item->consent_given_at?->toIso8601String(),
        ];
    }

    private function freeCode(): string
    {
        do {
            $code = 't'.random_int(1000, 999999);
        } while (TalentProfile::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
