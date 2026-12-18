<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Profile;

use App\Actions\Student\Profile\GetProfile;
use App\Actions\Student\Profile\SaveStudentSettings;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Student\Profile\UpdateProfileRequest;
use App\Http\Resources\Student\Profile\ProfileResource;
use App\Models\User;
use App\Rules\NigerianPhone;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    /**
     * The signed-in student's profile. Requires permission: student-profile.view.
     */
    public function show(Request $request, GetProfile $profile): ProfileResource
    {
        /** @var User $student */
        $student = $request->user();

        return new ProfileResource($profile->handle($student));
    }

    /**
     * Change name, phone, state or WhatsApp number. Requires permission: student-profile.update.
     */
    public function update(UpdateProfileRequest $request, SaveStudentSettings $save, GetProfile $profile): ProfileResource
    {
        /** @var User $student */
        $student = $request->user();
        $data = $request->safe()->only(['name', 'phone', 'state', 'whatsapp']);

        foreach (['phone', 'whatsapp'] as $number) {
            if (isset($data[$number])) {
                $data[$number] = NigerianPhone::normalize((string) $data[$number]);
            }
        }

        $student = $save->handle(
            student: $student,
            action: 'student.profile_updated',
            summary: 'updated their profile',
            account: array_intersect_key($data, array_flip(['name', 'phone'])),
            settings: array_intersect_key($data, array_flip(['state', 'whatsapp'])),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return new ProfileResource($profile->handle($student));
    }
}
