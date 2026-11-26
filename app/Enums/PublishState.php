<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Publication state of a video (the other content tables keep their existing columns).
 */
enum PublishState: string
{
    case Draft = 'draft';
    case Published = 'published';
}
