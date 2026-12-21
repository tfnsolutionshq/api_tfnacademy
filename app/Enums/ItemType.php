<?php

declare(strict_types=1);

namespace App\Enums;

enum ItemType: string
{
    case Video = 'video';
    case Document = 'document';
    case Assignment = 'assignment';
    case Quiz = 'quiz';
    case LiveClass = 'live_class';

    /** Items the learner may tick off themselves. Everything else completes through its own flow. */
    public function selfCompletable(): bool
    {
        return $this === self::Video || $this === self::Document;
    }
}
