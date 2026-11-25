<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Settings\GetAdminSettings;
use App\Actions\Admin\Settings\UpdateAdminSettings;
use App\Http\Requests\Admin\Settings\UpdateSettingsRequest;
use Illuminate\Http\JsonResponse;

class SettingsController extends AdminController
{
    /**
     * Academy profile, branding and feature flags. Requires permission: settings.view.
     */
    public function show(GetAdminSettings $getAdminSettings): JsonResponse
    {
        return $this->ok($getAdminSettings->handle());
    }

    /**
     * Update settings (partial). Requires permission: settings.update.
     */
    public function update(UpdateSettingsRequest $request, UpdateAdminSettings $updateAdminSettings): JsonResponse
    {
        return $this->ok($updateAdminSettings->handle($this->actor($request), $request->values()));
    }
}
