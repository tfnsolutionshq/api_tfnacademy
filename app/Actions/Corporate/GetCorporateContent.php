<?php

declare(strict_types=1);

namespace App\Actions\Corporate;

use App\Enums\CorporateContentSection;
use App\Enums\CorporateDeliveryPreference;
use App\Models\CorporateContent;
use App\Models\CorporateTrainingArea;
use Illuminate\Database\Eloquent\Collection;

/**
 * Retrieves active corporate training areas, formats, customisation options,
 * target audience, and delivery process steps.
 */
final class GetCorporateContent
{
    /**
     * @return array{
     *   training_areas: Collection<int, CorporateTrainingArea>,
     *   formats: list<array{name: string, description: string}>,
     *   customisation: list<array{name: string, description: string}>,
     *   who_we_train: list<string>,
     *   process_steps: list<array{step: int, title: string, description: string}>,
     *   delivery_options: list<string>
     * }
     */
    public function handle(): array
    {
        $trainingAreas = CorporateTrainingArea::query()
            ->active()
            ->get();

        $contents = CorporateContent::query()
            ->active()
            ->get()
            ->groupBy(fn (CorporateContent $item): string => $item->section->value);

        $formats = $contents->get(CorporateContentSection::Formats->value, collect())
            ->map(fn (CorporateContent $item): array => [
                'name' => $item->title,
                'description' => (string) ($item->description ?? ''),
            ])
            ->values()
            ->all();

        $customisation = $contents->get(CorporateContentSection::Customisation->value, collect())
            ->map(fn (CorporateContent $item): array => [
                'name' => $item->title,
                'description' => (string) ($item->description ?? ''),
            ])
            ->values()
            ->all();

        $whoWeTrain = $contents->get(CorporateContentSection::WhoWeTrain->value, collect())
            ->map(fn (CorporateContent $item): string => $item->title)
            ->values()
            ->all();

        $processSteps = $contents->get(CorporateContentSection::ProcessSteps->value, collect())
            ->map(fn (CorporateContent $item): array => [
                'step' => (int) ($item->metadata['step'] ?? $item->sort_order),
                'title' => $item->title,
                'description' => (string) ($item->description ?? ''),
            ])
            ->values()
            ->all();

        $deliveryOptions = array_map(
            static fn (CorporateDeliveryPreference $pref): string => $pref->value,
            CorporateDeliveryPreference::cases(),
        );

        return [
            'training_areas' => $trainingAreas,
            'formats' => $formats,
            'customisation' => $customisation,
            'who_we_train' => $whoWeTrain,
            'process_steps' => $processSteps,
            'delivery_options' => $deliveryOptions,
        ];
    }
}
