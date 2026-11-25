<?php

declare(strict_types=1);

namespace App\Actions\Admin\Files;

use App\Models\DataExport;
use App\Models\MediaAsset;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListFiles
{
    /**
     * @return Builder<MediaAsset>
     */
    public function query(): Builder
    {
        // Export files hold financial data and are reached only through their export.
        return MediaAsset::query()->where(static fn (Builder $query) => $query
            ->whereNull('collection')
            ->orWhere('collection', '!=', DataExport::COLLECTION));
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['original_name', 'alt_text'],
            filters: [
                'collection' => Filter::exact('collection'),
                'kind' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => match ((string) $value) {
                        'image' => $query->where('mime_type', 'like', 'image/%'),
                        'video' => $query->where('mime_type', 'like', 'video/%'),
                        default => $query->where('mime_type', 'application/pdf'),
                    },
                    ['string', 'in:image,pdf,video'],
                ),
                'uploaded_by' => Filter::exact('uploaded_by'),
            ],
            sorts: [
                'created_at' => 'created_at',
                'size_bytes' => 'size_bytes',
                'original_name' => 'original_name',
            ],
            defaultSort: '-created_at',
        );
    }
}
