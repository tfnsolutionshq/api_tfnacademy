<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * New programmes always start as drafts, so nothing reaches the public site until published.
 */
final class CreateProgramme
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data): Programme
    {
        return DB::transaction(function () use ($actor, $data): Programme {
            $name = (string) $data['name'];

            $programme = Programme::query()->create([
                'short_name' => $name,
                'icon' => 'book',
                'tags' => [],
                'tools_text' => '',
                'need_to_know' => '',
                'able_to_do' => '',
                'real_world_problem' => '',
                'proof_project' => '',
                'career_translation' => '',
                'sort_order' => ((int) Programme::query()->max('sort_order')) + 1,
                ...array_filter($data, static fn (mixed $value): bool => $value !== null),
                'slug' => $data['slug'] ?? $this->uniqueSlug($name),
            ]);

            $this->audit->record(
                actor: $actor,
                action: 'programme.created',
                target: $programme,
                metadata: ['slug' => $programme->slug],
                text: "Created programme {$programme->name}",
            );

            return $programme;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) !== '' ? Str::slug($name) : 'programme';
        $slug = $base;
        $suffix = 2;

        while (Programme::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
