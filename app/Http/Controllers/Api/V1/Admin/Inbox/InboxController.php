<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Actions\Admin\Inbox\DownloadCareerCv;
use App\Actions\Admin\Inbox\ListInboxRequests;
use App\Actions\Admin\Inbox\ManageInboxRequest;
use App\Actions\Admin\Inbox\PerformInboxAction;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Inbox\AssignRequestRequest;
use App\Http\Requests\Admin\Inbox\ChangeRequestStatusRequest;
use App\Http\Requests\Admin\Inbox\PerformRequestActionRequest;
use App\Http\Requests\Admin\Inbox\StoreRequestNoteRequest;
use App\Http\Resources\Admin\Inbox\InboxRequestDetailResource;
use App\Http\Resources\Admin\Inbox\InboxRequestResource;
use App\Http\Resources\Admin\Inbox\RequestNoteResource;
use App\Models\InboxRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InboxController extends AdminController
{
    /**
     * List the requests of every type you may view. Requires permission: any inbox type's view-any.
     */
    public function index(Request $request, ListInboxRequests $requests): AnonymousResourceCollection
    {
        return $this->paginated($requests->query($this->actor($request)), $request, $requests->definition(), InboxRequestResource::class);
    }

    /**
     * Requires permission: the request type's view.
     */
    public function show(InboxRequest $inboxRequest): InboxRequestDetailResource
    {
        return $this->detail($inboxRequest);
    }

    /**
     * Download a career applicant's CV. Requires permission: the request type's view.
     */
    public function cv(Request $request, InboxRequest $inboxRequest, DownloadCareerCv $download): StreamedResponse
    {
        return $download->handle($this->actor($request), $inboxRequest);
    }

    /**
     * Staff who can own this request. Requires permission: the request type's assign permission.
     */
    public function owners(InboxRequest $inboxRequest, ManageInboxRequest $manage): JsonResponse
    {
        $owners = $manage->candidates($inboxRequest)
            ->map(static fn (User $user): array => ['id' => $user->id, 'name' => $user->name]);

        return response()->json(['data' => $owners->values()->all()]);
    }

    /**
     * Requires permission: the request type's update permission.
     */
    public function status(ChangeRequestStatusRequest $request, InboxRequest $inboxRequest, ManageInboxRequest $manage): InboxRequestDetailResource
    {
        return $this->detail($manage->changeStatus($this->actor($request), $inboxRequest, $request->status()));
    }

    /**
     * Requires permission: the request type's assign permission.
     */
    public function owner(AssignRequestRequest $request, InboxRequest $inboxRequest, ManageInboxRequest $manage): InboxRequestDetailResource
    {
        return $this->detail($manage->assign($this->actor($request), $inboxRequest, $request->ownerId()));
    }

    /**
     * Requires permission: the request type's update permission.
     */
    public function note(StoreRequestNoteRequest $request, InboxRequest $inboxRequest, ManageInboxRequest $manage): JsonResponse
    {
        $note = $manage->addNote($this->actor($request), $inboxRequest, (string) $request->validated('body'));

        return $this->created(new RequestNoteResource($note->load('author')));
    }

    /**
     * Type-specific action. Requires permission: that action's permission for the request type.
     */
    public function action(
        PerformRequestActionRequest $request,
        InboxRequest $inboxRequest,
        string $action,
        PerformInboxAction $perform,
    ): InboxRequestDetailResource {
        return $this->detail($perform->handle($this->actor($request), $inboxRequest, $action, $request->note()));
    }

    private function detail(InboxRequest $request): InboxRequestDetailResource
    {
        return new InboxRequestDetailResource($request->load(['owner', 'source', 'notes.author']));
    }
}
