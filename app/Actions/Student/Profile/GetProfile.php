<?php

declare(strict_types=1);

namespace App\Actions\Student\Profile;

use App\Actions\Student\Shared\OwnRecords;
use App\Models\StudentProfile;
use App\Models\User;

final class GetProfile
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * State and WhatsApp come from the latest application until the student saves their own.
     *
     * @return array{name: string, email: string, phone: string|null, state: string|null, whatsapp: string|null}
     */
    public function handle(User $student): array
    {
        $profile = StudentProfile::forUser($student);
        $application = $profile->state === null || $profile->whatsapp === null
            ? $this->own->applications($student)->latest()->first()
            : null;

        return [
            'name' => $student->name,
            'email' => $student->email,
            'phone' => $student->phone,
            'state' => $profile->state ?? $application?->state,
            'whatsapp' => $profile->whatsapp ?? $application?->whatsapp,
        ];
    }
}
