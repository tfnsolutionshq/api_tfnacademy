<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\ClassroomPostType;
use App\Models\ClassroomPost;
use App\Models\Enrolment;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Storage\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * A learner's post or reply, in a classroom they are actively enrolled in.
 *
 *  - Students may post only a question or a discussion, never an announcement. A reply takes its parent's type, except
 *    that a reply under an announcement is stored as a discussion, so a learner never creates an announcement row.
 *  - Sending the same text again to the same place within 30 seconds returns the first post (idempotent double-click).
 *  - The learner's own enrolment row is locked while posting, so two simultaneous posts are handled one at a time.
 *  - The audit record names the post and cohort but never the text.
 */
final class CreatePost
{
    /** A repeat of the same text inside this many seconds is the same post. */
    public const DUPLICATE_WINDOW_SECONDS = 30;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly FileUploadService $uploads,
        private readonly RecordAuditLog $audit,
    ) {}

    /**
     * @return array{post: ClassroomPost, created: bool}
     */
    public function handle(
        User $student,
        Enrolment $enrolment,
        ?ClassroomPost $parent,
        ?ClassroomPostType $type,
        string $body,
        ?UploadedFile $attachment,
        ?string $ip = null,
        ?string $userAgent = null,
    ): array {
        $this->access->assertCanWrite($enrolment);

        $body = ClassroomText::clean($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => ['Write something first.']]);
        }

        if ($parent === null && ($type === null || $type === ClassroomPostType::Announcement)) {
            throw ValidationException::withMessages(['type' => ['You can post a question or a discussion.']]);
        }

        $media = $attachment !== null ? $this->store($attachment, $student) : null;

        try {
            $result = DB::transaction(fn (): array => $this->create($student, $enrolment, $parent, $type, $body, $media, $ip, $userAgent));
        } catch (Throwable $e) {
            $this->discard($media);

            throw $e;
        }

        // The repeat did not use the file that came with it.
        if (! $result['created']) {
            $this->discard($media);
        }

        return $result;
    }

    /**
     * @return array{post: ClassroomPost, created: bool}
     */
    private function create(User $student, Enrolment $enrolment, ?ClassroomPost $parent, ?ClassroomPostType $type, string $body, ?MediaAsset $media, ?string $ip, ?string $userAgent): array
    {
        // Lock the learner's own (existing) enrolment row, then check it is still active under the lock.
        $locked = Enrolment::query()->lockForUpdate()->findOrFail($enrolment->id);
        $this->access->assertCanWrite($locked);

        if ($parent !== null) {
            $parent = ClassroomPost::query()
                ->where('cohort_id', $locked->cohort_id)
                ->whereNull('parent_id')
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->find($parent->id);

            if ($parent === null) {
                throw new NotFoundHttpException;
            }
        }

        $existing = ClassroomPost::query()
            ->where('cohort_id', $locked->cohort_id)
            ->where('author_id', $student->id)
            ->where('parent_id', $parent?->id)
            ->where('body', $body)
            ->whereNull('removed_at')
            ->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_WINDOW_SECONDS))
            ->first();

        if ($existing instanceof ClassroomPost) {
            return ['post' => $existing, 'created' => false];
        }

        $kind = $parent !== null
            ? ($parent->type === ClassroomPostType::Announcement ? ClassroomPostType::Discussion : $parent->type)
            : $type;

        $post = ClassroomPost::query()->create([
            'cohort_id' => $locked->cohort_id,
            'parent_id' => $parent?->id,
            'author_id' => $student->id,
            'type' => $kind,
            'body' => $body,
            'posted_as_admin' => false,
            'attachment_media_asset_id' => $media?->id,
        ]);

        $this->audit->handle(
            $student,
            $parent === null ? 'classroom.student_post_created' : 'classroom.student_reply_created',
            $post,
            ['cohort_id' => $post->cohort_id, 'type' => $post->type->value, 'parent_id' => $post->parent_id, 'has_attachment' => $media !== null],
            $ip,
            $userAgent,
        );

        return ['post' => $post, 'created' => true];
    }

    /**
     * Stores the file privately; a refusal from the upload service is reported against the `attachment` field.
     */
    private function store(UploadedFile $attachment, User $student): MediaAsset
    {
        try {
            return $this->uploads->store($attachment, $student, ClassroomPost::ATTACHMENT_COLLECTION);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['attachment' => array_values(Arr::flatten($e->errors()))]);
        }
    }

    private function discard(?MediaAsset $media): void
    {
        if ($media === null) {
            return;
        }

        Storage::disk($media->disk)->delete($media->path);
        $media->forceDelete();
    }
}
