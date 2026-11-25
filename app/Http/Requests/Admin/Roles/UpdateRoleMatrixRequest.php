<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Roles;

use App\Actions\Admin\Roles\PermissionMatrix;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoleMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'levels' => ['required', 'array', 'min:1'],
            'levels.*' => ['required', 'string', Rule::in(PermissionMatrix::LEVELS)],
        ];
    }

    /**
     * Rejects unknown area names (the matrix only accepts the configured areas).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $areas = array_keys(app(PermissionMatrix::class)->areas());
                $levels = $this->input('levels');

                if (! is_array($levels)) {
                    return;
                }

                foreach (array_keys($levels) as $area) {
                    if (! in_array((string) $area, $areas, true)) {
                        $validator->errors()->add("levels.{$area}", "Unknown area [{$area}].");
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function levels(): array
    {
        /** @var array<string, string> $levels */
        $levels = $this->validated('levels');

        return $levels;
    }
}
