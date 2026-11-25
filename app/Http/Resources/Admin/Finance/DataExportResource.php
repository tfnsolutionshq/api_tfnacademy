<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Finance;

use App\Http\Resources\Admin\AdminResource;
use App\Models\DataExport;
use App\Models\User;
use App\Services\Storage\SignedMediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin DataExport
 */
class DataExportResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $signer = app(SignedMediaUrl::class);
        $expiresAt = $signer->expiry();
        $media = $this->mediaAsset;
        $url = $media !== null && $user instanceof User ? $signer->for($media, $user, $expiresAt) : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status->value,
            'row_count' => $this->row_count,
            'download_url' => $url,
            'download_url_expires_at' => $url !== null ? $this->iso($expiresAt) : null,
            'created_at' => $this->iso($this->created_at),
            'completed_at' => $this->iso($this->completed_at),
        ];
    }
}
