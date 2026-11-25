<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Hub;

use App\Actions\Admin\Hub\GetHubDashboard;
use App\Actions\Admin\Hub\ListHubAdminSpaces;
use App\Actions\Admin\Hub\UpdateHubRates;
use App\Actions\Admin\Hub\UpdateHubSpace;
use App\Actions\Admin\Settings\UpdateAdminSettings;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Hub\UpdateHubRatesRequest;
use App\Http\Resources\Admin\HubSpaceResource;
use App\Models\HubSpace;
use App\Support\HubHours;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class HubSpaceController extends AdminController
{
    /**
     * Spaces with their rates. Requires permission: hub-bookings.view-any.
     */
    public function index(Request $request, ListHubAdminSpaces $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), HubSpaceResource::class);
    }

    /**
     * Requires permission: hub-pricing.manage.
     */
    public function rates(UpdateHubRatesRequest $request, HubSpace $space, UpdateHubRates $update): HubSpaceResource
    {
        /** @var array<string, string|int|float> $rates */
        $rates = $request->validated();

        return new HubSpaceResource($update->handle($this->actor($request), $space, $rates));
    }

    /**
     * Guest cap / capacity and features. Requires permission: hub-spaces.manage.
     */
    public function update(Request $request, HubSpace $space, UpdateHubSpace $update): HubSpaceResource
    {
        $values = $request->validate([
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
            'features' => ['sometimes', 'present', 'array', 'max:20'],
            'features.*' => ['required', 'string', 'max:120'],
        ]);

        if ($values === []) {
            throw ValidationException::withMessages(['capacity' => 'Nothing to update.']);
        }

        if (isset($values['capacity'])) {
            $values['capacity'] = (int) $values['capacity'];
        }

        return new HubSpaceResource($update->handle($this->actor($request), $space, $values));
    }

    /**
     * Requires permission: hub-bookings.view-any.
     */
    public function hours(): JsonResponse
    {
        return $this->ok(HubHours::current());
    }

    /**
     * Requires permission: hub-spaces.manage.
     */
    public function updateHours(Request $request, UpdateAdminSettings $update): JsonResponse
    {
        $validated = $request->validate([
            'opening_time' => ['sometimes', 'required', 'date_format:H:i'],
            'closing_time' => ['sometimes', 'required', 'date_format:H:i'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages(['opening_time' => 'No times provided.']);
        }

        $hours = [...HubHours::current(), ...$validated];

        if ($hours['opening_time'] >= $hours['closing_time']) {
            throw ValidationException::withMessages(['closing_time' => 'Closing time must be after opening time.']);
        }

        $update->handle($this->actor($request), [
            'hub.opening_time' => $hours['opening_time'],
            'hub.closing_time' => $hours['closing_time'],
        ]);

        return $this->ok(HubHours::current());
    }

    /**
     * Today at the hub. Requires permission: hub-bookings.view-any.
     */
    public function overview(GetHubDashboard $dashboard): JsonResponse
    {
        return $this->ok($dashboard->handle());
    }
}
