<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Settings;

use App\Actions\Settings\GetPublicSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Settings\PublicSettingsResource;

class PublicSettingsController extends ApiController
{
    /**
     * Retrieve public platform settings (contact details, standard fee, payment window).
     *
     * Public endpoint (no permission required).
     */
    public function __invoke(GetPublicSettings $action): PublicSettingsResource
    {
        return new PublicSettingsResource($action->handle());
    }
}
