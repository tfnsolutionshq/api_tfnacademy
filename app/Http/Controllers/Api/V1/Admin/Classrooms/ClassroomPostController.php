<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Classrooms;

use App\Actions\Admin\Classrooms\CreateClassroomPost;
use App\Actions\Admin\Classrooms\LikeClassroomPost;
use App\Actions\Admin\Classrooms\ListClassroomPosts;
use App\Actions\Admin\Classrooms\ModerateClassroomPost;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Classrooms\RemoveClassroomPostRequest;
use App\Http\Requests\Admin\Classrooms\StoreClassroomPostRequest;
use App\Http\Resources\Admin\Classrooms\ClassroomPostResource;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ClassroomPostController extends AdminController
{
    /**
     * Requires permission: classrooms.view-any.
     */
    public function index(Request $request, Cohort $cohort, ListClassroomPosts $posts): AnonymousResourceCollection
    {
        return $this->paginated($posts->query($cohort, $this->actor($request)), $request, $posts->definition(), ClassroomPostResource::class);
    }

    /**
     * Post or reply as admin. Requires permission: classrooms.post.
     */
    public function store(StoreClassroomPostRequest $request, Cohort $cohort, CreateClassroomPost $action): JsonResponse
    {
        $post = $action->handle($this->actor($request), $cohort, $request->validated(), $request->file('attachment'));

        return $this->created(new ClassroomPostResource($post));
    }

    /**
     * Toggle like on any post. Requires permission: classrooms.like.
     */
    public function like(Request $request, Cohort $cohort, ClassroomPost $classroomPost, LikeClassroomPost $action): ClassroomPostResource
    {
        return new ClassroomPostResource($action->handle($this->actor($request), $classroomPost));
    }

    /**
     * Requires permission: classrooms.pin.
     */
    public function pin(Request $request, Cohort $cohort, ClassroomPost $classroomPost, ModerateClassroomPost $action): ClassroomPostResource
    {
        return new ClassroomPostResource($action->pin($this->actor($request), $classroomPost, true));
    }

    /**
     * Requires permission: classrooms.pin.
     */
    public function unpin(Request $request, Cohort $cohort, ClassroomPost $classroomPost, ModerateClassroomPost $action): ClassroomPostResource
    {
        return new ClassroomPostResource($action->pin($this->actor($request), $classroomPost, false));
    }

    /**
     * Remove a post (kept for the record). Requires permission: classrooms.remove.
     */
    public function destroy(RemoveClassroomPostRequest $request, Cohort $cohort, ClassroomPost $classroomPost, ModerateClassroomPost $action): ClassroomPostResource
    {
        return new ClassroomPostResource($action->remove($this->actor($request), $classroomPost, $request->validated('reason')));
    }
}
