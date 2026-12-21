<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Actions\Student\Shared\ShortName;
use App\Models\ClassroomPost;
use App\Models\User;

/**
 * One classroom post as a learner sees it. Other people are shown by display name only: a student as first name and last
 * initial, staff by name with `is_staff`. No ids, emails or phone numbers of anyone else, and never the removal reason
 * or who removed it. `body` is plain text: show it as text, never as HTML.
 */
final class PostPresenter
{
    public function __construct(private readonly AttachmentUrl $urls) {}

    /**
     * @param  list<ClassroomPost>|null  $replies  already-loaded replies to embed (top-level posts only)
     * @return array<string, mixed>
     */
    public function handle(ClassroomPost $post, User $viewer, ?array $replies = null): array
    {
        $isReply = $post->parent_id !== null;
        $author = $post->author;

        $row = [
            'id' => $post->id,
            'cohort_id' => $post->cohort_id,
            'parent_id' => $post->parent_id,
            'type' => $post->type->value,
            'body' => $post->body,
            'author' => [
                'name' => $author === null ? 'Former member' : ($post->posted_as_admin ? $author->name : ShortName::of($author->name)),
                'is_staff' => $post->posted_as_admin,
            ],
            'is_mine' => $post->author_id !== null && $post->author_id === $viewer->id,
            'pinned' => $post->pinned_at !== null,
            'attachment' => $this->attachment($post, $viewer),
            'likes_count' => (int) $post->getAttribute('likes_count'),
            'liked_by_me' => (bool) $post->getAttribute('liked_by_me'),
            'created_at' => $post->created_at?->utc()->toIso8601String(),
        ];

        if (! $isReply) {
            $row['replies_count'] = (int) $post->getAttribute('replies_count');
            $row['replies'] = array_map(fn (ClassroomPost $reply): array => $this->handle($reply, $viewer), $replies ?? []);
        }

        return $row;
    }

    /**
     * @return array{kind: string, mime_type: string, size_bytes: int, url: string}|null
     */
    private function attachment(ClassroomPost $post, User $viewer): ?array
    {
        $asset = $post->attachment;

        if ($asset === null) {
            return null;
        }

        return [
            'kind' => str_starts_with((string) $asset->mime_type, 'image/') ? 'image' : 'pdf',
            'mime_type' => (string) $asset->mime_type,
            'size_bytes' => (int) $asset->size_bytes,
            'url' => $this->urls->for($post, $viewer),
        ];
    }
}
