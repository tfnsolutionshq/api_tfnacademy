<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use App\Support\Settings\SettingsRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Payload shape: `{"profile": {"name": "..."}, "features": {"hub": false}}`. Rules come from the registry.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (SettingsRegistry::GROUPS as $group) {
            $rules[$group] = ['sometimes', 'array'];
        }

        foreach (SettingsRegistry::definitions() as $key => $definition) {
            $rules[$key] = ['sometimes', ...$definition['rules']];
        }

        return $rules;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $submitted = array_keys(Arr::dot($this->except('_token')));
                $known = array_keys(SettingsRegistry::definitions());

                if ($submitted === []) {
                    $validator->errors()->add('settings', 'Provide at least one setting to update.');

                    return;
                }

                foreach ($submitted as $key) {
                    if (! in_array($key, $known, true)) {
                        $validator->errors()->add($key, "Unknown setting [{$key}].");
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, mixed> flat `group.name` => value
     */
    public function values(): array
    {
        return Arr::dot($this->validated());
    }
}
