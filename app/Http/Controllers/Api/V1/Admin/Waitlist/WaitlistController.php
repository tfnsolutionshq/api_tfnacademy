<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Waitlist;

use App\Actions\Admin\Waitlist\ListWaitlist;
use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Resources\Admin\Waitlist\WaitlistEntryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WaitlistController extends AdminController
{
    /**
     * People waiting for a programme. Requires permission: applications.view-any.
     */
    public function index(Request $request, ListWaitlist $list): AnonymousResourceCollection
    {
        return $this->paginated($list->query(), $request, $list->definition(), WaitlistEntryResource::class);
    }
}
