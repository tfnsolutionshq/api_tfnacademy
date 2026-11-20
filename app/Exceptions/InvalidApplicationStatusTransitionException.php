<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ApplicationStatus;
use App\Enums\ApplicationType;
use DomainException;

/**
 * Thrown when an application status transition violates the allowed lifecycle graph.
 */
final class InvalidApplicationStatusTransitionException extends DomainException
{
    public static function forTransition(
        ApplicationType $type,
        ApplicationStatus $from,
        ApplicationStatus $to,
    ): self {
        return new self(sprintf(
            'Cannot transition %s application from [%s] to [%s].',
            $type->value,
            $from->value,
            $to->value,
        ));
    }
}
