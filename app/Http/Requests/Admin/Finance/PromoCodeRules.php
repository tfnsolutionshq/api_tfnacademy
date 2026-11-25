<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Finance;

use App\Enums\PromoCodeType;
use App\Rules\NairaAmount;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Shared validation and column mapping for discount codes. `value` is a whole percentage for percent codes
 * and a naira amount for flat codes (stored as kobo).
 */
trait PromoCodeRules
{
    /**
     * @return list<mixed>
     */
    protected function valueRules(?PromoCodeType $type): array
    {
        return $type === PromoCodeType::Flat
            ? [new NairaAmount(minNaira: 1)]
            : ['integer', 'min:1', 'max:100'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function commonRules(): array
    {
        return [
            'label' => ['nullable', 'string', 'max:255'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, mixed> column => value, only for the fields that were sent
     */
    protected function columns(PromoCodeType $type): array
    {
        $data = $this->validated();
        $columns = [];

        if (array_key_exists('label', $data)) {
            $columns['label'] = $data['label'];
        }

        if (array_key_exists('usage_limit', $data)) {
            $columns['max_redemptions'] = $data['usage_limit'] === null ? null : (int) $data['usage_limit'];
        }

        foreach (['starts_at', 'expires_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $columns[$field] = $data[$field] === null ? null : CarbonImmutable::parse((string) $data[$field], 'UTC')->utc();
            }
        }

        if (array_key_exists('value', $data)) {
            $columns['value'] = $type === PromoCodeType::Flat
                ? Money::fromNairaString($data['value'])->kobo()
                : (int) $data['value'];
        }

        return $columns;
    }
}
