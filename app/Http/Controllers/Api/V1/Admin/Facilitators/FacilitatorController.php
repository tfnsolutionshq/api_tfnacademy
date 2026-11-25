<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Facilitators;

use App\Actions\Admin\Cohorts\AssignFacilitator;
use App\Actions\Admin\Facilitators\InviteFacilitator;
use App\Actions\Admin\Facilitators\ListFacilitators;
use App\Actions\Admin\People\AccountBoundary;
use App\Actions\Admin\People\SendAccountLink;
use App\Actions\Admin\Staff\SetStaffActive;
use App\Enums\FacilitatorRole;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Requests\Admin\Facilitators\AssignCohortRequest;
use App\Http\Requests\Admin\Facilitators\InviteFacilitatorRequest;
use App\Http\Resources\Admin\FacilitatorResource;
use App\Models\Cohort;
use App\Models\User;
use App\Notifications\FacilitatorInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FacilitatorController extends AdminController
{
    /**
     * List facilitators and their cohorts. Requires permission: facilitators.view-any.
     */
    public function index(Request $request, ListFacilitators $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), FacilitatorResource::class);
    }

    /**
     * Requires permission: facilitators.view.
     */
    public function show(User $instructor): FacilitatorResource
    {
        return $this->resource($instructor);
    }

    /**
     * Invite a new facilitator. Requires permission: facilitators.create.
     */
    public function store(InviteFacilitatorRequest $request, InviteFacilitator $invite): JsonResponse
    {
        /** @var array{name: string, email: string, phone?: string|null} $data */
        $data = $request->validated();

        return $this->created($this->resource($invite->handle($this->actor($request), $data)));
    }

    /**
     * Requires permission: facilitators.update.
     */
    public function resendInvite(Request $request, User $instructor, AccountBoundary $boundary, SendAccountLink $link): FacilitatorResource
    {
        $boundary->assertOnly($instructor, AccountBoundary::FACILITATOR);
        $link->invite($this->actor($request), $instructor, 'facilitator', static fn (string $token): FacilitatorInvitationNotification => new FacilitatorInvitationNotification($token));

        return $this->resource($instructor);
    }

    /**
     * Requires permission: facilitators.update.
     */
    public function activate(Request $request, User $instructor, AccountBoundary $boundary, SetStaffActive $setActive): FacilitatorResource
    {
        $boundary->assertOnly($instructor, AccountBoundary::FACILITATOR);

        return $this->resource($setActive->handle($this->actor($request), $instructor, true, 'facilitator'));
    }

    /**
     * Deactivate, revoke tokens and remove from every cohort. Requires permission: facilitators.update.
     */
    public function deactivate(Request $request, User $instructor, AccountBoundary $boundary, SetStaffActive $setActive): FacilitatorResource
    {
        $boundary->assertOnly($instructor, AccountBoundary::FACILITATOR);

        return $this->resource($setActive->handle($this->actor($request), $instructor, false, 'facilitator'));
    }

    /**
     * Assign to a cohort (or change the role there). Requires permissions: facilitators.update, cohorts.update.
     */
    public function assign(AssignCohortRequest $request, User $instructor, AssignFacilitator $assign): FacilitatorResource
    {
        $assign->handle(
            $this->actor($request),
            Cohort::query()->findOrFail((string) $request->validated('cohort_id')),
            $instructor->id,
            FacilitatorRole::from((string) $request->validated('role')),
        );

        return $this->resource($instructor);
    }

    private function resource(User $facilitator): FacilitatorResource
    {
        return new FacilitatorResource($facilitator->load(ListFacilitators::RELATIONS));
    }
}
