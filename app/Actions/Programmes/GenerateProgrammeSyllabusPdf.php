<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Cohort;
use App\Models\Setting;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;

/**
 * Generates a downloadable PDF syllabus from a published programme's curriculum data.
 */
final class GenerateProgrammeSyllabusPdf
{
    public function __construct(
        private readonly ShowProgramme $showProgramme,
    ) {}

    /**
     * @return array{filename: string, content: string}
     */
    public function handle(string $slug): array
    {
        $programme = $this->showProgramme->handle($slug);

        /** @var Cohort|null $activeCohort */
        $activeCohort = $programme->openCohorts->first();
        $money = $activeCohort !== null
            ? $activeCohort->effectiveMoney(null, $programme)
            : Money::fromKobo($programme->price_override_kobo ?? Setting::courseFeeKobo(), Setting::currency());

        $generatedAt = CarbonImmutable::now((string) config('tfn.display_timezone', 'Africa/Lagos'))
            ->format('j M Y');

        $pdf = Pdf::loadView('pdf.syllabus', [
            'programme' => $programme,
            'formattedFee' => $money->format(),
            'generatedAt' => $generatedAt,
        ])->setPaper('a4');

        return [
            'filename' => "tfn-academy-{$programme->slug}-syllabus.pdf",
            'content' => $pdf->output(),
        ];
    }
}
