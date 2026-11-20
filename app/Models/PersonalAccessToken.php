<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum personal access token using UUID primary and polymorphic keys.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use HasUuids;
}
