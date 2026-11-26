<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Admin\Reports\BuildReport;
use App\Actions\Admin\Reports\GetDashboard;
use App\Enums\ReportType;
use App\Http\Requests\Admin\Reports\ReportRequest;
use App\Http\Resources\Admin\ActivityResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends AdminController
{
    /**
     * Headline figures and what needs attention; blocks depend on the caller's permissions. Requires: admin.access.
     */
    public function dashboard(Request $request, GetDashboard $dashboard): JsonResponse
    {
        $data = $dashboard->handle($this->actor($request));

        if (isset($data['recent_activity'])) {
            $data['recent_activity'] = ActivityResource::collection($data['recent_activity'])->resolve($request);
        }

        return $this->ok($data);
    }

    /**
     * One report, optionally narrowed with `from` and `to` (Y-m-d). Requires permission: reports.view.
     */
    public function show(ReportRequest $request, string $report, BuildReport $build): JsonResponse
    {
        $type = ReportType::from($report);
        $period = $request->period();

        return $this->ok($build->handle($type, $period), ['report' => $type->value, ...$period->toArray()]);
    }
}
