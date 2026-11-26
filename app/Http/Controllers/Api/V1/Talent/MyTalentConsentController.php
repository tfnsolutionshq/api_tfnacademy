<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Talent;

use App\Actions\Talent\SetTalentConsent;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Talent\UpdateMyTalentConsentRequest;
use App\Http\Resources\Talent\MyTalentConsentResource;
use App\Models\TalentProfile;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A signed-in student's consent for their own talent profile. Scoped by ownership: no profile id is accepted.
 */
class MyTalentConsentController extends ApiController
{
    /**
     * The caller's own profile and consent state (404 when they have no profile).
     */
    public function show(Request $request): MyTalentConsentResource
    {
        return new MyTalentConsentResource($this->own($request));
    }

    /**
     * Give or withdraw consent. Withdrawing removes the profile from the website at once.
     */
    public function update(UpdateMyTalentConsentRequest $request, SetTalentConsent $action): MyTalentConsentResource
    {
        /** @var User $user */
        $user = $request->user();

        return new MyTalentConsentResource(
            $action->handle($user, $this->own($request), $request->boolean('consent'), byStaff: false),
        );
    }

    private function own(Request $request): TalentProfile
    {
        return TalentProfile::query()->where('user_id', $request->user()?->getAuthIdentifier())->firstOrFail();
    }
}
