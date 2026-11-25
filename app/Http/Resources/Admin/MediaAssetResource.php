<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Storage\FileUploadService;
use App\Services\Storage\SignedMediaUrl;
use Illuminate\Http\Request;

/**
 * @mixin MediaAsset
 */
class MediaAssetResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $signer = app(SignedMediaUrl::class);
        $expiresAt = $signer->expiry();

        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'kind' => FileUploadService::ALLOWED[$this->mime_type]['kind'] ?? 'other',
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'alt_text' => $this->alt_text,
            'collection' => $this->collection,
            'uploaded_by' => $this->uploaded_by,
            'download_url' => $user instanceof User ? $signer->for($this->resource, $user, $expiresAt) : null,
            'download_url_expires_at' => $this->iso($expiresAt),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
