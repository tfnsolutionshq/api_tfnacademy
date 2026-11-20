<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Application;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched after a paid or scholarship application is committed to the database.
 */
final class ApplicationSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Application $application,
    ) {}
}
