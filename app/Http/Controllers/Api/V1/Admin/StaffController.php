<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\People\SendAccountLink;
use App\Actions\Admin\Staff\CreateStaff;
use App\Actions\Admin\Staff\DeleteStaff;
use App\Actions\Admin\Staff\ListStaff;
use App\Actions\Admin\Staff\SetStaffActive;
use App\Actions\Admin\Staff\SyncStaffRoles;
use App\Actions\Admin\Staff\UpdateStaff;
use App\Http\Requests\Admin\Staff\StoreStaffRequest;
use App\Http\Requests\Admin\Staff\SyncStaffRolesRequest;
use App\Http\Requests\Admin\Staff\UpdateStaffRequest;
use App\Http\Resources\Admin\StaffResource;
use App\Models\User;
use App\Notifications\StaffInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StaffController extends AdminController
{
    /**
     * List staff. Requires permission: users.view-any.
     */
    public function index(Request $request, ListStaff $listStaff): AnonymousResourceCollection
    {
        return $this->paginated($listStaff->query(), $request, $listStaff->definition(), StaffResource::class);
    }

    /**
     * Show a staff member. Requires permission: users.view.
     */
    public function show(User $staff): StaffResource
    {
        return new StaffResource($staff->load('roles'));
    }

    /**
     * Create a staff account and email a set-password link. Requires permission: users.create.
     */
    public function store(StoreStaffRequest $request, CreateStaff $createStaff): JsonResponse
    {
        /** @var list<string> $roles */
        $roles = $request->validated('roles');

        $staff = $createStaff->handle(
            $this->actor($request),
            $request->safe()->only(['name', 'email', 'phone']),
            $roles,
        );

        return $this->created(new StaffResource($staff));
    }

    /**
     * Update a staff member's profile. Requires permission: users.update.
     */
    public function update(UpdateStaffRequest $request, User $staff, UpdateStaff $updateStaff): StaffResource
    {
        return new StaffResource($updateStaff->handle($this->actor($request), $staff, $request->validated()));
    }

    /**
     * Deactivate a staff account and revoke its tokens. Requires permission: users.update.
     */
    public function deactivate(Request $request, User $staff, SetStaffActive $setStaffActive): StaffResource
    {
        return new StaffResource($setStaffActive->handle($this->actor($request), $staff, false));
    }

    /**
     * Re-activate a staff account. Requires permission: users.update.
     */
    public function activate(Request $request, User $staff, SetStaffActive $setStaffActive): StaffResource
    {
        return new StaffResource($setStaffActive->handle($this->actor($request), $staff, true));
    }

    /**
     * Email a new set-password link to a staff member who has not set one. Requires permission: users.update.
     */
    public function resendInvite(Request $request, User $staff, SendAccountLink $link): StaffResource
    {
        $link->invite($this->actor($request), $staff, 'staff', static fn (string $token): StaffInvitationNotification => new StaffInvitationNotification($token));

        return new StaffResource($staff->load('roles'));
    }

    /**
     * Replace a staff member's roles. Requires permission: users.assign-roles.
     */
    public function syncRoles(SyncStaffRolesRequest $request, User $staff, SyncStaffRoles $syncStaffRoles): StaffResource
    {
        /** @var list<string> $roles */
        $roles = $request->validated('roles');

        return new StaffResource($syncStaffRoles->handle($this->actor($request), $staff, $roles));
    }

    /**
     * Delete (soft) a staff account. Requires permission: users.delete.
     */
    public function destroy(Request $request, User $staff, DeleteStaff $deleteStaff): JsonResponse
    {
        $deleteStaff->handle($this->actor($request), $staff);

        return $this->noContent();
    }
}
