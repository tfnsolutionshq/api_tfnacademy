<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Profile;

use App\Actions\Student\Profile\SaveStudentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Profile\UpdateNotificationPreferencesRequest;
use App\Http\Resources\Student\Profile\NotificationPreferencesResource;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Http\Request;

class NotificationPreferenceController extends ApiController
{
    /**
     * Which channels the student receives messages on. Requires permission: student-profile.view.
     */
    public function show(Request $request): NotificationPreferencesResource
    {
        /** @var User $student */
        $student = $request->user();

        return new NotificationPreferencesResource(StudentProfile::forUser($student));
    }

    /**
     * Switch channels on or off. Requires permission: student-profile.update.
     */
    public function update(UpdateNotificationPreferencesRequest $request, SaveStudentSettings $save): NotificationPreferencesResource
    {
        /** @var User $student */
        $student = $request->user();

        $save->handle(
            student: $student,
            action: 'student.notification_preferences_updated',
            summary: 'changed their notification preferences',
            settings: [
                'notify_email' => $request->boolean('email'),
                'notify_whatsapp' => $request->boolean('whatsapp'),
                'notify_in_app' => $request->boolean('in_app'),
            ],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return new NotificationPreferencesResource(StudentProfile::forUser($student));
    }
}
