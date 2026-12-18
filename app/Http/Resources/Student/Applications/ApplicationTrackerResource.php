<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Applications;

use App\Http\Resources\Applications\Tracker\TrackerResource;
use App\Models\Application;

/**
 * @mixin Application
 */
class ApplicationTrackerResource extends TrackerResource {}
