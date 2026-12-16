<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Settings\UpdateStandardFee;
use App\Http\Requests\Admin\Settings\UpdateStandardFeeRequest;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class StandardFeeController extends AdminController
{
    /**
     * The standard fee. Requires permission: settings.view.
     */
    public function show(): JsonResponse
    {
        $kobo = Setting::courseFeeKobo();

        return $this->ok([
            'fee_kobo' => $kobo,
            'fee' => Money::fromKobo($kobo, 'NGN')->nairaString(),
        ]);
    }

    /**
     * Change the standard fee (naira). Requires permission: settings.update.
     */
    public function update(UpdateStandardFeeRequest $request, UpdateStandardFee $action): JsonResponse
    {
        $action->handle($this->actor($request), $request->feeKobo());

        return $this->show();
    }
}
