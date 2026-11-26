<?php

declare(strict_types=1);

namespace App\Enums;

enum ClassroomPostType: string
{
    case Announcement = 'announcement';
    case Discussion = 'discussion';
    case Question = 'question';
}
