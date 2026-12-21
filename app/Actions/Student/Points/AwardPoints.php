<?php

declare(strict_types=1);

namespace App\Actions\Student\Points;

use App\Enums\EnrolmentStatus;
use App\Enums\PointSource;
use App\Models\Enrolment;
use App\Models\PointAward;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Pays points for one learning event, once. The event is identified by (enrolment, source type, source id): a completed
 * item, a graded submission, a passed quiz attempt. A repeat of the same event, or two requests racing, writes nothing
 * (a unique key decides), so points cannot be farmed by repeating an action. Nothing is paid for a withdrawn enrolment or
 * for a source worth 0 points. The value in force at the time is stored with the award.
 * Past work is NOT backfilled: only events that happen after this ships earn points.
 */
final class AwardPoints
{
    public function __construct(private readonly PointValues $values) {}

    public function handle(string $enrolmentId, PointSource $source, string $sourceId, ?CarbonInterface $at = null): ?PointAward
    {
        $points = $this->values->for($source);

        if ($points <= 0) {
            return null;
        }

        $enrolment = Enrolment::query()->find($enrolmentId, ['id', 'status']);

        if (! $enrolment instanceof Enrolment || ! in_array($enrolment->status, [EnrolmentStatus::Active, EnrolmentStatus::Completed], true)) {
            return null;
        }

        // Insert and let the unique key decide a race: no locking read of a row that may not exist.
        try {
            return PointAward::query()->create([
                'enrolment_id' => $enrolment->id,
                'source_type' => $source,
                'source_id' => $sourceId,
                'points' => $points,
                'awarded_at' => $at ?? now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
