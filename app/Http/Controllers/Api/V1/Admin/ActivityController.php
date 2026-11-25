<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Audit\ListActivity;
use App\Http\Resources\Admin\ActivityResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ActivityController extends AdminController
{
    /**
     * Activity log. Requires permission: audit-logs.view-any.
     */
    public function index(Request $request, ListActivity $listActivity): AnonymousResourceCollection
    {
        return $this->paginated($listActivity->query(), $request, $listActivity->definition(), ActivityResource::class);
    }
}
