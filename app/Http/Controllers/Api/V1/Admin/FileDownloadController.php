<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\ClassroomPost;
use App\Models\DataExport;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams a private file for a valid signed URL. The signature (checked by the `signed` middleware) proves the link
 * was issued to user `u`; this controller re-checks that the user is still active and still holds `media.view-any`
 * (`payments.export` for payment export files,
 * `classrooms.view-any` for classroom attachments).
 */
class FileDownloadController extends AdminController
{
    public function __invoke(Request $request, MediaAsset $media): StreamedResponse
    {
        $user = User::query()->find((string) $request->query('u'));

        // Export files and classroom attachments have their own permission, not media library access.
        $permission = match ($media->collection) {
            DataExport::COLLECTION => 'payments.export',
            ClassroomPost::ATTACHMENT_COLLECTION => 'classrooms.view-any',
            default => 'media.view-any',
        };

        if (! $user instanceof User || ! $user->is_active || ! Gate::forUser($user)->allows($permission)) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $disk = Storage::disk($media->disk);

        if (! $disk->exists($media->path)) {
            throw new NotFoundHttpException;
        }

        $extension = pathinfo($media->path, PATHINFO_EXTENSION);

        return $disk->response($media->path, 'file-'.$media->getKey().'.'.$extension, [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
