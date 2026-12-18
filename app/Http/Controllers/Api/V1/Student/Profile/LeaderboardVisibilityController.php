<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Profile;

use App\Actions\Student\Profile\SaveStudentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Profile\UpdateLeaderboardVisibilityRequest;
use App\Http\Resources\Student\Profile\LeaderboardVisibilityResource;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Http\Request;

class LeaderboardVisibilityController extends ApiController
{
    /**
     * Whether the student appears on leaderboards. Requires permission: student-profile.view.
     */
    public function show(Request $request): LeaderboardVisibilityResource
    {
        /** @var User $student */
        $student = $request->user();

        return new LeaderboardVisibilityResource(StudentProfile::forUser($student));
    }

    /**
     * Show or hide the student on leaderboards. Requires permission: student-profile.update.
     */
    public function update(UpdateLeaderboardVisibilityRequest $request, SaveStudentSettings $save): LeaderboardVisibilityResource
    {
        /** @var User $student */
        $student = $request->user();

        $save->handle(
            student: $student,
            action: 'student.leaderboard_visibility_updated',
            summary: 'changed their leaderboard visibility',
            settings: ['leaderboard_visible' => $request->boolean('visible')],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return new LeaderboardVisibilityResource(StudentProfile::forUser($student));
    }
}
