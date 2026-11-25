<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Programme;
use Illuminate\Http\Request;

/**
 * Read-only public programme payload: everything in {@see ProgrammeDetailResource} plus the website settings.
 * `price_override_kobo` is deliberately not shown until payments charge it (admin Stage 4).
 *
 * @mixin Programme
 */
class PublicProgrammeResource extends ProgrammeDetailResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        if (! $this->show_price) {
            $data['fee_kobo'] = null;
            $data['fee'] = null;
        }

        return [
            ...$data,
            'is_kids' => $this->is_kids,
            'version' => $this->version,
            'show_price' => $this->show_price,
            'has_syllabus_file' => $this->syllabus_media_asset_id !== null,
        ];
    }
}
