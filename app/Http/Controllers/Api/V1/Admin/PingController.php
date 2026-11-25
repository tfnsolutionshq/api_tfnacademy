<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PingController extends AdminController
{
    /**
     * Proves the admin gate end to end. Requires permission: admin.access.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        return $this->ok([
            'status' => 'ok',
            'user' => ['id' => $user->id, 'name' => $user->name],
        ]);
    }
}
