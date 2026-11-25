<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Cohorts;

use App\Enums\CohortMode;
use App\Rules\NairaAmount;
use Illuminate\Validation\Rule;

final class CohortRules
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $creating): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$required, 'string', 'max:255'],
            'mode' => [...$required, Rule::enum(CohortMode::class)],
            'capacity' => [...$required, 'integer', 'min:0', 'max:10000'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($creating ? ['after_or_equal:start_date'] : [])],
            'fee' => ['sometimes', 'nullable', new NairaAmount(minNaira: 1)],
            'venue' => ['sometimes', 'nullable', 'string', 'max:255'],
            'whatsapp_link' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'weekly_days' => ['sometimes', 'nullable', 'array', 'max:7'],
            'weekly_days.*' => ['required', 'distinct', Rule::in(self::DAYS)],
            'start_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'session_minutes' => ['sometimes', 'nullable', 'integer', 'min:15', 'max:720'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toColumns(array $data): array
    {
        if (array_key_exists('capacity', $data)) {
            $data['seats_total'] = (int) $data['capacity'];
            unset($data['capacity']);
        }

        return $data;
    }
}
