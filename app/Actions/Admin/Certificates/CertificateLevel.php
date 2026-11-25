<?php

declare(strict_types=1);

namespace App\Actions\Admin\Certificates;

use App\Enums\ProgrammeLevelKind;
use App\Models\Application;
use App\Models\ProgrammeLevel;
use Illuminate\Validation\ValidationException;

/**
 * Which level a certificate names: the one given, the programme's only level, or the learner's starting point.
 */
final class CertificateLevel
{
    public function handle(string $programmeId, ?string $requested, ?Application $application = null): string
    {
        $levels = ProgrammeLevel::query()
            ->where('programme_id', $programmeId)
            ->get()
            ->map(static fn (ProgrammeLevel $level): string => $level->kind->value)
            ->all();

        if ($levels === []) {
            $levels = [ProgrammeLevelKind::SingleCourse->value];
        }

        if ($requested !== null) {
            if (! in_array($requested, $levels, true)) {
                throw ValidationException::withMessages(['level' => ['This programme has no such level: choose one of '.implode(', ', $levels).'.']]);
            }

            return $requested;
        }

        if (count($levels) === 1) {
            return $levels[0];
        }

        $startingPoint = $application?->starting_point->value;

        if ($startingPoint !== null && in_array($startingPoint, $levels, true)) {
            return $startingPoint;
        }

        throw ValidationException::withMessages(['level' => ['Choose the level: '.implode(' or ', $levels).'.']]);
    }
}
