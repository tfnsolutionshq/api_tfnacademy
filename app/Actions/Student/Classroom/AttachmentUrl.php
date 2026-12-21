<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Models\ClassroomPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Short-lived signed link to a classroom attachment, bound to the user it was issued to. The download route checks the
 * account, permission and cohort again (see ClassroomAttachmentController).
 */
final class AttachmentUrl
{
    public function for(ClassroomPost $post, User $student): string
    {
        return URL::temporarySignedRoute(
            'student.signed.classroom.attachment',
            CarbonImmutable::now('UTC')->addMinutes((int) config('tfn.uploads.signed_url_minutes', 10)),
            ['post' => $post->id, 'u' => $student->id],
        );
    }
}
