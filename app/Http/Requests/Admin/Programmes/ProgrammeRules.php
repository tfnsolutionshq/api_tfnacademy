<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Enums\ProgrammeLevelKind;
use App\Models\Programme;
use Illuminate\Validation\Rule;

/**
 * Validation rules shared by the programme create, update, content and preview requests.
 */
final class ProgrammeRules
{
    /**
     * @return array<string, mixed>
     */
    public static function details(?Programme $programme = null, bool $creating = false): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];
        $optional = ['sometimes', 'nullable', 'string', 'max:5000'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'category_id' => [...$required, 'uuid', Rule::exists('programme_categories', 'id')->whereNull('deleted_at')],
            'tagline' => [...$required, 'string', 'max:255'],
            'slug' => [
                'sometimes', 'nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('programmes', 'slug')->ignore($programme?->getKey()),
            ],
            'short_name' => ['sometimes', 'required', 'string', 'max:255'],
            'icon' => ['sometimes', 'required', 'string', 'max:100'],
            'need_to_know' => $optional,
            'able_to_do' => $optional,
            'real_world_problem' => $optional,
            'proof_project' => $optional,
            'career_translation' => $optional,
            'is_kids' => ['sometimes', 'required', 'boolean'],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            ...self::tags(),
            ...self::tools(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tags(string $presence = 'sometimes'): array
    {
        return [
            'tags' => [$presence, 'present', 'array', 'max:20'],
            'tags.*' => ['required', 'string', 'max:50', 'distinct'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tools(string $presence = 'sometimes'): array
    {
        return ['tools_text' => [$presence, 'present', 'nullable', 'string', 'max:2000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function certifications(string $presence = 'sometimes'): array
    {
        return [
            'certifications' => [$presence, 'present', 'array', 'max:30'],
            'certifications.*' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function levels(string $presence = 'sometimes'): array
    {
        return [
            'levels' => [$presence, 'present', 'array', 'max:3'],
            'levels.*.kind' => ['required', 'distinct', Rule::enum(ProgrammeLevelKind::class)],
            'levels.*.prerequisites' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'levels.*.expectations' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'levels.*.modules' => ['present', 'array', 'max:60'],
            'levels.*.modules.*.id' => ['sometimes', 'uuid'],
            'levels.*.modules.*.name' => ['required', 'string', 'max:255'],
            'levels.*.modules.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'levels.*.modules.*.is_capstone' => ['sometimes', 'boolean'],
            'levels.*.modules.*.is_certification_prep' => ['sometimes', 'boolean'],
            'levels.*.projects' => ['sometimes', 'array', 'max:30'],
            'levels.*.projects.*.id' => ['sometimes', 'uuid'],
            'levels.*.projects.*.label' => ['required', 'string', 'max:255'],
            'levels.*.projects.*.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'levels.*.projects.*.is_capstone' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Non-null text columns accept null from clients as "empty".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        foreach (['tools_text', 'need_to_know', 'able_to_do', 'real_world_problem', 'proof_project', 'career_translation'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] === null) {
                $data[$column] = '';
            }
        }

        if (array_key_exists('slug', $data) && $data['slug'] === null) {
            unset($data['slug']);
        }

        return $data;
    }
}
