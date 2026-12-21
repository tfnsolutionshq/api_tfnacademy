<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Scholarships;

use App\Actions\Admin\Settings\GetAdminSettings;
use App\Actions\Admin\Settings\UpdateAdminSettings;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AptitudeTestSettingsController extends AdminController
{
    /**
     * Returns the aptitude test settings (pass mark, duration, attempts).
     * Requires permission: scholarships.view.
     */
    public function show(GetAdminSettings $getSettings): JsonResponse
    {
        $all = $getSettings->handle();

        return $this->ok($all['scholarships'] ?? []);
    }

    /**
     * Updates the aptitude test settings.
     * Requires permission: scholarships.update.
     */
    public function update(Request $request, UpdateAdminSettings $updateSettings): JsonResponse
    {
        $validated = $request->validate([
            'test_pass_mark' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'test_minutes' => ['sometimes', 'integer', 'min:5', 'max:180'],
            'test_attempts' => ['sometimes', 'integer', 'min:1', 'max:5'],
        ]);

        $flat = [];
        foreach ($validated as $name => $value) {
            $flat["scholarships.{$name}"] = $value;
        }

        if ($flat === []) {
            throw ValidationException::withMessages(['test_pass_mark' => 'No settings provided.']);
        }

        $result = $updateSettings->handle($this->actor($request), $flat);

        return $this->ok($result['scholarships'] ?? []);
    }
}
