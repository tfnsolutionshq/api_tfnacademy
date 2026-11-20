<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Talent;

use App\Actions\Talent\ListTalentProfiles;
use App\Actions\Talent\ShowTalentProfile;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Talent\ListTalentRequest;
use App\Http\Resources\Talent\TalentProfileResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TalentController extends ApiController
{
    /**
     * List published and consented graduate talent profiles with optional programme slug filter.
     *
     * Public endpoint (no permission required).
     */
    public function index(ListTalentRequest $request, ListTalentProfiles $action): AnonymousResourceCollection
    {
        $profiles = $action->handle(
            programmeSlug: $request->programmeSlug(),
            page: $request->page(),
            perPage: $request->perPage(),
        );

        return TalentProfileResource::collection($profiles);
    }

    /**
     * Retrieve a single published and consented talent profile by code.
     *
     * Public endpoint (no permission required).
     */
    public function show(string $code, ShowTalentProfile $action): TalentProfileResource
    {
        return new TalentProfileResource($action->handle($code));
    }
}
