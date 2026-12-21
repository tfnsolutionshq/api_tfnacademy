<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Classroom;

use App\Actions\Student\Classroom\ClassroomAccess;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams a classroom attachment for a valid signed URL. The signature proves the link was issued to user `u` for this
 * post; this controller re-checks everything that may have changed: the account is active with no password change
 * pending and still holds the classroom permission, the user still has a readable enrolment in the post's cohort, and
 * the post (and its parent) is not removed. Otherwise 403, or 404 when there is nothing to send.
 */
class ClassroomAttachmentController extends ApiController
{
    public function __invoke(Request $request, string $post, ClassroomAccess $access): Response
    {
        $user = User::query()->find((string) $request->query('u'));

        if (! $user instanceof User || ! $user->is_active || $user->must_change_password
            || ! Gate::forUser($user)->allows('student.access') || ! Gate::forUser($user)->allows('student-classroom.view')) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        try {
            $found = $access->post($user, $post)['post'];
        } catch (NotFoundHttpException) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $asset = $found->attachment;

        if ($asset === null) {
            throw new NotFoundHttpException;
        }

        $disk = Storage::disk($asset->disk);

        if (! $disk->exists($asset->path)) {
            throw new NotFoundHttpException;
        }

        $isImage = str_starts_with((string) $asset->mime_type, 'image/');
        $name = 'classroom-'.$found->id.'.'.pathinfo($asset->path, PATHINFO_EXTENSION);
        $headers = [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];
        $disposition = $isImage ? 'inline' : 'attachment';

        if (config("filesystems.disks.{$asset->disk}.driver") === 'local') {
            return response()->file($disk->path($asset->path), $headers)->setContentDisposition($disposition, $name);
        }

        return $disk->response($asset->path, $name, $headers, $disposition);
    }
}
