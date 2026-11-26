<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Support\Integrations;
use Illuminate\Http\JsonResponse;

class IntegrationController extends AdminController
{
    /**
     * Each integration's switch and whether credentials exist (never the credentials). Switches are saved with
     * PUT /admin/settings under `integrations`. Requires permission: settings.view.
     */
    public function __invoke(): JsonResponse
    {
        $list = [];

        foreach (Integrations::ALL as $key => $integration) {
            $list[] = [
                'key' => $key,
                'label' => $integration['label'],
                'enabled' => Integrations::enabled($key),
                'configured' => Integrations::configured($key),
                'effect' => $integration['effect'],
            ];
        }

        return $this->ok(['integrations' => $list]);
    }
}
