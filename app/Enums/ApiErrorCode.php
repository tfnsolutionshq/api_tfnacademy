<?php

declare(strict_types=1);

namespace App\Enums;

enum ApiErrorCode: string
{
    case ValidationFailed = 'VALIDATION_FAILED';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case Conflict = 'CONFLICT';
    case TooManyRequests = 'RATE_LIMITED';
    case BadRequest = 'BAD_REQUEST';
    case InternalError = 'INTERNAL_ERROR';
    case AccountDeactivated = 'ACCOUNT_DEACTIVATED';
    case PasswordChangeRequired = 'PASSWORD_CHANGE_REQUIRED';
    case FeatureDisabled = 'FEATURE_DISABLED';
    case NoActiveCohort = 'NO_ACTIVE_COHORT';
}
