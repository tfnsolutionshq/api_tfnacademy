<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Finance;

use App\Actions\Admin\Finance\FinanceKpis;
use App\Actions\Admin\Finance\FundingSummary;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Finance\FinanceKpisRequest;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class FinanceController extends AdminController
{
    /**
     * Finance headline figures. Optional `from` / `to` dates. Requires permission: payments.view-any.
     */
    public function kpis(FinanceKpisRequest $request, FinanceKpis $action): JsonResponse
    {
        return $this->ok($this->withNaira($action->handle($request->validated('from'), $request->validated('to'))));
    }

    /**
     * Awarded value per scholarship. Requires permission: payments.view-any.
     */
    public function fundingSummary(FundingSummary $action): JsonResponse
    {
        return $this->ok($this->withNaira($action->handle()));
    }

    /**
     * Adds the naira string `x` beside every integer `x_kobo`.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function withNaira(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result[$key] = is_array($value) ? $this->withNaira($value) : $value;

            if (is_string($key) && str_ends_with($key, '_kobo') && is_int($value)) {
                $result[substr($key, 0, -5)] = Money::fromKobo($value)->nairaString();
            }
        }

        /** @var array<string, mixed> $result */
        return $result;
    }
}
