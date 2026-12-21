<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What earns points. Each source has an editable value in settings (`points.{value}`).
 */
enum PointSource: string
{
    case ItemCompleted = 'item_completed';
    case AssignmentGraded = 'assignment_graded';
    case QuizPassed = 'quiz_passed';

    public function settingKey(): string
    {
        return 'points.'.$this->value;
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::ItemCompleted => 10,
            self::AssignmentGraded => 20,
            self::QuizPassed => 30,
        };
    }
}
