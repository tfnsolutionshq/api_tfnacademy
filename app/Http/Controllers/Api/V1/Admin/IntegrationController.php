<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Integrations\PresentIntegrations;
use App\Actions\Admin\Integrations\SaveIntegration;
use App\Http\Requests\Admin\Integrations\IntegrationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationController extends AdminController
{
    /**
     * Built-in and added integrations. Secret keys are never returned. Requires permission: settings.view.
     */
    public function index(PresentIntegrations $present): JsonResponse
    {
        return $this->ok(['integrations' => $present->all()]);
    }

    /**
     * Add an integration, or save details against a built-in of the same name. Requires: integrations.manage
     * (and settings.update to switch a built-in on or off).
     */
    public function store(IntegrationRequest $request, SaveIntegration $action, PresentIntegrations $present): JsonResponse
    {
        [$key, $integration] = $action->create($this->actor($request), $request->validated());

        return $this->created($present->one($key, $integration));
    }

    /**
     * Fields left out are kept; null clears an optional one. Requires: integrations.manage
     * (and settings.update to switch a built-in on or off).
     */
    public function update(IntegrationRequest $request, string $integrationKey, SaveIntegration $action, PresentIntegrations $present): JsonResponse
    {
        $integration = $action->update($this->actor($request), $integrationKey, $request->validated());

        return $this->ok($present->one($integrationKey, $integration));
    }

    /**
     * Remove an added integration (not a built-in). Requires permission: integrations.manage.
     */
    public function destroy(Request $request, string $integrationKey, SaveIntegration $action): JsonResponse
    {
        $action->delete($this->actor($request), $integrationKey);

        return $this->noContent();
    }
}
