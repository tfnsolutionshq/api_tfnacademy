<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Concerns;

use App\Support\Money;

/**
 * The single place admin amounts (naira) become integer kobo. Pair with the NairaAmount rule.
 */
trait ConvertsNairaToKobo
{
    /**
     * Validated data with each naira field `x` replaced by the integer kobo column `x_column`.
     *
     * @param  array<string, string>  $map  naira input name => kobo column name
     * @return array<string, mixed>
     */
    protected function withKobo(array $map): array
    {
        $data = $this->validated();

        foreach ($map as $input => $column) {
            if (! array_key_exists($input, $data)) {
                continue;
            }

            $data[$column] = $data[$input] === null ? null : Money::fromNairaString($data[$input])->kobo();
            unset($data[$input]);
        }

        return $data;
    }
}
