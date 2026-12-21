<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Student\Classroom;

use App\Actions\Student\Classroom\ClassroomAccess;
use App\Actions\Student\Classroom\CreatePost;
use App\Actions\Student\Classroom\DeleteOwnPost;
use App\Actions\Student\Classroom\ListPosts;
use App\Actions\Student\Classroom\PostPresenter;
use App\Actions\Student\Classroom\SetPostLike;
use App\Actions\Student\Home\DeriveStudentState;
use App\Actions\Student\Home\ResolveOwnEnrolment;
use App\Enums\ClassroomPostType;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Student\Concerns\RespondsWithoutCohort;
use App\Http\Requests\Student\Classroom\ClassroomRequest;
use App\Http\Requests\Student\Classroom\StorePostRequest;
use App\Http\Requests\Student\Classroom\StoreReplyRequest;
use App\Http\Resources\Student\Classroom\ClassroomResource;
use App\Models\ClassroomPost;
use App\Models\User;
use App\Support\ListQuery\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The classroom of a cohort the learner belongs to: read with an active or completed enrolment, write with an active one.
 * A post in any other cohort is the same 404 as one that does not exist. Text is plain text: show it as text, never HTML.
 */
class ClassroomController extends ApiController
{
    use RespondsWithoutCohort;

    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly PostPresenter $presenter,
        private readonly ListPosts $posts,
    ) {}

    /**
     * Posts of my classroom: pinned first, then newest, with `replies_count`, `likes_count`, `liked_by_me` and the latest
     * 3 replies of each (the rest come from the replies list). `?cohort_id=` picks a cohort (default: my most recent
     * active one; 404 for a cohort I may not read, 409 NO_ACTIVE_COHORT when I have none). Query: `q` (text),
     * `filter[type|mine]`, `sort=created_at|-created_at`, `page`, `per_page` (default 15, max 100); anything else is 422.
     * Requires permission: student-classroom.view.
     */
    public function index(ClassroomRequest $request, ResolveOwnEnrolment $resolve, DeriveStudentState $state): AnonymousResourceCollection|JsonResponse
    {
        $student = $this->student($request);
        $enrolment = $resolve->forRequest($student, $this->cohortId($request));

        if ($enrolment === null || $enrolment->cohort_id === null) {
            return $this->noActiveCohort($student, $state);
        }

        $page = ListQuery::paginate($this->posts->query((string) $enrolment->cohort_id, $student), $request, $this->posts->definition($student));
        /** @var list<ClassroomPost> $items */
        $items = $page->items();
        $replies = $this->posts->latestReplies(array_map(static fn (ClassroomPost $post): string => $post->id, $items), $student);

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (ClassroomPost $post): array => $this->presenter->handle($post, $student, $replies[$post->id] ?? []));

        return ClassroomResource::collection($rows);
    }

    /**
     * One post of one of my classrooms with its latest 3 replies. Someone else's, a removed one, or an unknown id is 404.
     * Requires permission: student-classroom.view.
     */
    public function show(string $post, Request $request): ClassroomResource
    {
        $student = $this->student($request);
        $found = $this->visible($student, $post);

        if ($found->parent_id !== null) {
            return new ClassroomResource($this->presenter->handle($found, $student));
        }

        $replies = $this->posts->latestReplies([$found->id], $student);

        return new ClassroomResource($this->presenter->handle($found, $student, $replies[$found->id] ?? []));
    }

    /**
     * Replies of a post, oldest first. `sort=created_at|-created_at`, `page`, `per_page`. Requires permission:
     * student-classroom.view.
     */
    public function replies(string $post, Request $request): AnonymousResourceCollection
    {
        $student = $this->student($request);
        $found = $this->visible($student, $post);
        $page = ListQuery::paginate($this->posts->repliesQuery($found, $student), $request, $this->posts->repliesDefinition());

        /** @var LengthAwarePaginator<int, array<string, mixed>> $rows */
        $rows = $page->through(fn (ClassroomPost $reply): array => $this->presenter->handle($reply, $student));

        return ClassroomResource::collection($rows);
    }

    /**
     * Start a question or a discussion (never an announcement: 422). Body up to 2000 characters, optional `attachment`
     * (JPG, PNG, WebP or PDF, up to 5 MB). Needs an active enrolment (403 once completed). 201, or 200 with the first post
     * when the same text was just sent. Requires permission: student-classroom.post.
     */
    public function store(StorePostRequest $request, ResolveOwnEnrolment $resolve, CreatePost $create, DeriveStudentState $state): JsonResponse
    {
        $student = $this->student($request);
        $enrolment = $resolve->forRequest($student, $this->cohortId($request));

        if ($enrolment === null || $enrolment->cohort_id === null) {
            return $this->noActiveCohort($student, $state);
        }

        $result = $create->handle(
            $student,
            $enrolment,
            null,
            ClassroomPostType::from((string) $request->validated('type')),
            (string) $request->validated('body'),
            $request->file('attachment'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->respondWithPost($result, $student);
    }

    /**
     * Reply to a post of my classroom. Body up to 1000 characters, optional `attachment`. Replying to a reply is not
     * possible (404). Needs an active enrolment. Requires permission: student-classroom.post.
     */
    public function reply(string $post, StoreReplyRequest $request, CreatePost $create): JsonResponse
    {
        $student = $this->student($request);
        $found = $this->access->post($student, $post);

        if ($found['post']->parent_id !== null) {
            abort(404);
        }

        $result = $create->handle(
            $student,
            $found['enrolment'],
            $found['post'],
            null,
            (string) $request->validated('body'),
            $request->file('attachment'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->respondWithPost($result, $student);
    }

    /**
     * Like a post or reply. Idempotent: liking twice leaves one like. Needs an active enrolment. Requires permission:
     * student-classroom.like.
     */
    public function like(string $post, Request $request, SetPostLike $likes): ClassroomResource
    {
        return $this->setLike($post, $request, $likes, true);
    }

    /**
     * Take back a like. Idempotent. Requires permission: student-classroom.like.
     */
    public function unlike(string $post, Request $request, SetPostLike $likes): ClassroomResource
    {
        return $this->setLike($post, $request, $likes, false);
    }

    /**
     * Delete my own post or reply (403 for anyone else's, staff posts included). The post and its replies disappear for
     * everyone. Needs an active enrolment. Requires permission: student-classroom.post.
     */
    public function destroy(string $post, Request $request, DeleteOwnPost $delete): Response
    {
        $student = $this->student($request);
        $found = $this->access->post($student, $post);

        $delete->handle($student, $found['enrolment'], $found['post'], $request->ip(), $request->userAgent());

        return response()->noContent();
    }

    private function setLike(string $post, Request $request, SetPostLike $likes, bool $liked): ClassroomResource
    {
        $student = $this->student($request);
        $found = $this->access->post($student, $post);

        return new ClassroomResource($likes->handle($student, $found['enrolment'], $found['post'], $liked));
    }

    /**
     * @param  array{post: ClassroomPost, created: bool}  $result
     */
    private function respondWithPost(array $result, User $student): JsonResponse
    {
        $post = ClassroomPost::query()
            ->with(['author:id,name', 'attachment'])
            ->withCount(['replies' => static fn ($q) => $q->whereNull('removed_at'), 'likes'])
            ->withExists(['likes as liked_by_me' => static fn ($q) => $q->where('user_id', $student->id)])
            ->findOrFail($result['post']->id);

        return response()->json(['data' => $this->presenter->handle($post, $student)], $result['created'] ? 201 : 200);
    }

    private function visible(User $student, string $postId): ClassroomPost
    {
        $post = $this->access->post($student, $postId)['post'];

        return ClassroomPost::query()
            ->with(['author:id,name', 'attachment'])
            ->withCount(['replies' => static fn ($q) => $q->whereNull('removed_at'), 'likes'])
            ->withExists(['likes as liked_by_me' => static fn ($q) => $q->where('user_id', $student->id)])
            ->findOrFail($post->id);
    }

    private function student(Request $request): User
    {
        /** @var User $student */
        $student = $request->user();

        return $student;
    }

    private function cohortId(Request $request): ?string
    {
        $cohortId = $request->input('cohort_id');

        return is_string($cohortId) ? $cohortId : null;
    }
}
