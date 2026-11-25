<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Finance;

use App\Actions\Admin\Finance\DeletePromoCode;
use App\Actions\Admin\Finance\ListPromoCodes;
use App\Actions\Admin\Finance\SavePromoCode;
use App\Actions\Admin\Finance\TogglePromoCode;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Finance\StorePromoCodeRequest;
use App\Http\Requests\Admin\Finance\TogglePromoCodeRequest;
use App\Http\Requests\Admin\Finance\UpdatePromoCodeRequest;
use App\Http\Resources\Admin\Finance\PromoCodeResource;
use App\Models\PromoCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PromoCodeController extends AdminController
{
    /**
     * List discount codes (campaign and scholarship). Requires permission: promo-codes.view-any.
     */
    public function index(Request $request, ListPromoCodes $codes): AnonymousResourceCollection
    {
        return $this->paginated($codes->query(), $request, $codes->definition(), PromoCodeResource::class);
    }

    /**
     * Requires permission: promo-codes.view-any.
     */
    public function show(PromoCode $promoCode): PromoCodeResource
    {
        return new PromoCodeResource($promoCode);
    }

    /**
     * Create a campaign code. Requires permission: promo-codes.create.
     */
    public function store(StorePromoCodeRequest $request, SavePromoCode $action): JsonResponse
    {
        return $this->created(new PromoCodeResource($action->create($this->actor($request), $request->attributesForCreate())));
    }

    /**
     * Edit a campaign code. Requires permission: promo-codes.update.
     */
    public function update(UpdatePromoCodeRequest $request, PromoCode $promoCode, SavePromoCode $action): PromoCodeResource
    {
        return new PromoCodeResource($action->update($this->actor($request), $promoCode, $request->attributesForUpdate()));
    }

    /**
     * Switch a code on or off. Requires permission: promo-codes.update.
     */
    public function toggle(TogglePromoCodeRequest $request, PromoCode $promoCode, TogglePromoCode $action): PromoCodeResource
    {
        return new PromoCodeResource($action->handle($this->actor($request), $promoCode, $request->boolean('is_active')));
    }

    /**
     * Delete an unused campaign code. Requires permission: promo-codes.delete.
     */
    public function destroy(Request $request, PromoCode $promoCode, DeletePromoCode $action): JsonResponse
    {
        $action->handle($this->actor($request), $promoCode);

        return $this->noContent();
    }
}
