<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A cohort's classroom as a learner reads it: visible top-level posts, pinned first and then newest, with a few of the
 * latest replies embedded (the rest through the replies list). Removed posts and replies never appear, and a removed
 * post takes its replies with it.
 */
final class ListPosts
{
    /** How many of the latest replies come with each post in the list. */
    public const EMBEDDED_REPLIES = 3;

    /**
     * @return Builder<ClassroomPost>
     */
    public function query(Cohort|string $cohort, User $student): Builder
    {
        $cohortId = $cohort instanceof Cohort ? $cohort->id : $cohort;

        return ClassroomPost::query()
            ->where('cohort_id', $cohortId)
            ->whereNull('parent_id')
            ->whereNull('removed_at')
            // Pinned posts always come first, whatever the requested order.
            ->orderByDesc('classroom_posts.pinned_at')
            ->with(['author:id,name', 'attachment'])
            ->withCount([
                'replies' => static fn (Builder $q): Builder => $q->whereNull('removed_at'),
                'likes',
            ])
            ->withExists(['likes as liked_by_me' => static fn (Builder $q): Builder => $q->where('user_id', $student->id)]);
    }

    public function definition(User $student): ListDefinition
    {
        return new ListDefinition(
            search: ['body'],
            filters: [
                'type' => Filter::in('type'),
                'mine' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->where('author_id', $student->id)
                        : $query->where(static fn (Builder $q): Builder => $q->whereNull('author_id')->orWhere('author_id', '!=', $student->id)),
                    Filter::BOOLEAN_RULES,
                ),
            ],
            sorts: ['created_at' => 'created_at'],
            defaultSort: '-created_at',
        );
    }

    /**
     * Replies of one post, oldest first.
     *
     * @return Builder<ClassroomPost>
     */
    public function repliesQuery(ClassroomPost $post, User $student): Builder
    {
        return ClassroomPost::query()
            ->where('parent_id', $post->id)
            ->where('cohort_id', $post->cohort_id)
            ->whereNull('removed_at')
            ->with(['author:id,name', 'attachment'])
            ->withCount('likes')
            ->withExists(['likes as liked_by_me' => static fn (Builder $q): Builder => $q->where('user_id', $student->id)]);
    }

    public function repliesDefinition(): ListDefinition
    {
        return new ListDefinition(search: ['body'], filters: [], sorts: ['created_at' => 'created_at'], defaultSort: 'created_at');
    }

    /**
     * The latest few visible replies for each of the given posts, in one query (a window function per post), shown
     * oldest first.
     *
     * @param  list<string>  $postIds
     * @return array<string, list<ClassroomPost>> by post id
     */
    public function latestReplies(array $postIds, User $student): array
    {
        if ($postIds === []) {
            return [];
        }

        // Pick the ids of the latest few replies per post with a window function, then load them with their counts.
        $ranked = DB::table('classroom_posts')
            ->select('id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY parent_id ORDER BY created_at DESC, id DESC) as reply_rank')
            ->whereIn('parent_id', $postIds)
            ->whereNull('removed_at');

        $ids = DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('reply_rank', '<=', self::EMBEDDED_REPLIES)
            ->pluck('id')
            ->all();

        $replies = ClassroomPost::query()
            ->whereIn('id', $ids)
            ->with(['author:id,name', 'attachment'])
            ->withCount('likes')
            ->withExists(['likes as liked_by_me' => static fn (Builder $q): Builder => $q->where('user_id', $student->id)])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $byPost = [];

        foreach ($replies as $reply) {
            $byPost[(string) $reply->parent_id][] = $reply;
        }

        return $byPost;
    }
}
