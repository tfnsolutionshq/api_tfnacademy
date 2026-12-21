<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Learn;

use App\Actions\Student\Learn\LearningCatalogue;
use App\Actions\Student\Learn\UnlockRule;
use App\Enums\EnrolmentStatus;
use App\Enums\ItemType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams a private item file for a valid signed URL. The signature proves the link was issued to user `u` for
 * enrolment `e`; this controller then re-checks everything that may have changed: the user is still active, still
 * holds the student permissions and has no password change pending, the enrolment is still theirs and readable, the
 * item is still published, visible to them and open. Anything that does not add up is a 403 or a 404.
 */
class StudentFileDownloadController extends ApiController
{
    public function __invoke(Request $request, string $item, LearningCatalogue $catalogue, UnlockRule $unlock): Response
    {
        $user = User::query()->find((string) $request->query('u'));

        if (! $user instanceof User || ! $user->is_active || $user->must_change_password
            || ! Gate::forUser($user)->allows('student.access') || ! Gate::forUser($user)->allows('student-courses.view')) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $enrolment = Enrolment::query()
            ->whereKey((string) $request->query('e'))
            ->where('user_id', $user->id)
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->whereNotNull('cohort_id')
            ->with(['cohort', 'application'])
            ->first();

        if (! $enrolment instanceof Enrolment) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $found = $catalogue->findItem($enrolment, $item);

        if (! $found instanceof ModuleItem || ! in_array($found->type, [ItemType::Video, ItemType::Document], true) || $found->mediaAsset === null) {
            throw new NotFoundHttpException;
        }

        if ($unlock->state($found->module, $enrolment)['locked']) {
            throw new AccessDeniedHttpException('This download link is no longer valid.');
        }

        $asset = $found->mediaAsset;
        $disk = Storage::disk($asset->disk);

        if (! $disk->exists($asset->path)) {
            throw new NotFoundHttpException;
        }

        $name = 'item-'.$found->id.'.'.pathinfo($asset->path, PATHINFO_EXTENSION);
        $headers = [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $disposition = $found->type === ItemType::Video ? 'inline' : 'attachment';

        // A local file is served with HTTP range support, so a video can be sought; other disks are streamed.
        if (config("filesystems.disks.{$asset->disk}.driver") === 'local') {
            return response()->file($disk->path($asset->path), $headers)->setContentDisposition($disposition, $name);
        }

        return $disk->response($asset->path, $name, $headers, $disposition);
    }
}
