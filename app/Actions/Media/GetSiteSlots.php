<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Models\SiteSlot;

/**
 * Returns a slot_key => public URL map (null when no public asset is assigned).
 */
final class GetSiteSlots
{
    /**
     * @return array{
     *   slots: array<string, string|null>,
     *   alt_texts: array<string, string|null>
     * }
     */
    public function handle(): array
    {
        $records = SiteSlot::query()
            ->with('mediaAsset')
            ->orderBy('slot_key')
            ->get();

        $slots = [];
        $altTexts = [];

        foreach ($records as $slot) {
            $slots[$slot->slot_key] = $slot->resolvedUrl();
            $altTexts[$slot->slot_key] = $slot->alt_text ?? $slot->mediaAsset?->alt_text;
        }

        return [
            'slots' => $slots,
            'alt_texts' => $altTexts,
        ];
    }
}
