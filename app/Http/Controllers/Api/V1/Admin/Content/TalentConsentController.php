<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Content;

use App\Actions\Talent\SetTalentConsent;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Content\TalentConsentRequest;
use App\Http\Resources\Admin\Content\ContentResource;
use App\Models\TalentProfile;

class TalentConsentController extends AdminController
{
    /**
     * Record written consent (or its withdrawal) for a graduate with no linked account.
     * Requires permission: talent.publish.
     */
    public function __invoke(TalentConsentRequest $request, string $talentProfile, SetTalentConsent $action): ContentResource
    {
        $profile = $action->handle(
            $this->actor($request),
            TalentProfile::query()->findOrFail($talentProfile),
            $request->boolean('consent'),
            byStaff: true,
            note: $request->validated('note'),
        );

        return new ContentResource($profile->load(['programme', 'user', 'mediaAsset']));
    }
}
