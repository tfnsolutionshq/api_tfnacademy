<?php

declare(strict_types=1);

namespace App\Actions\Admin\Finance;

use App\Enums\ScholarshipDecision;
use App\Models\Scholarship;
use App\Models\ScholarshipApplicationDetail;

/**
 * Value awarded per scholarship, from the figures stored at award time.
 */
final class FundingSummary
{
    /**
     * @return array{scholarships: list<array{id: string, name: string, percent: int, awards: int, awarded_kobo: int}>, total_awards: int, total_awarded_kobo: int}
     */
    public function handle(): array
    {
        $awards = ScholarshipApplicationDetail::query()
            ->where('decision', ScholarshipDecision::Awarded->value)
            ->with('application')
            ->get()
            ->groupBy(static fn (ScholarshipApplicationDetail $detail): string => (string) $detail->application?->scholarship_id);

        $rows = Scholarship::withTrashed()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(static fn (Scholarship $s): bool => ! $s->trashed() || $awards->has($s->id))
            ->map(static fn (Scholarship $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'percent' => $s->percent,
                'awards' => $awards->get($s->id)?->count() ?? 0,
                'awarded_kobo' => (int) ($awards->get($s->id)?->sum('awarded_value_kobo') ?? 0),
            ])
            ->values();

        return [
            'scholarships' => array_values($rows->all()),
            'total_awards' => (int) $rows->sum('awards'),
            'total_awarded_kobo' => (int) $rows->sum('awarded_kobo'),
        ];
    }
}
