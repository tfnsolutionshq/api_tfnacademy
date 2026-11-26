<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Content\Types\ContentType;
use App\Contracts\HasPublicMedia;
use App\Enums\AuditKind;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Storage\FileUploadService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

/**
 * Uploads a record's photo, cover or video (privately) and replaces any previous one.
 */
final class AttachContentMedia
{
    public function __construct(
        private readonly FileUploadService $uploads,
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, ContentType $type, Model $item, UploadedFile $file, ?string $altText): Model
    {
        $media = $this->uploads->store($file, $actor, 'cms-'.$type->collection()->value, $altText);

        try {
            return DB::transaction(function () use ($actor, $type, $item, $media): Model {
                $item = $type->query()->lockForUpdate()->findOrFail($item->getKey());

                if (! $item instanceof HasPublicMedia) {
                    throw new LogicException('This collection takes no uploads.');
                }

                $previous = $item->getAttribute($item->mediaIdColumn());
                $item->setAttribute($item->mediaIdColumn(), $media->id);
                $item->save();

                $old = $previous !== null ? MediaAsset::query()->find($previous) : null;

                if ($old !== null) {
                    $old->delete();
                    DB::afterCommit(static fn () => Storage::disk($old->disk)->delete($old->path));
                }

                $this->audit->record(
                    actor: $actor,
                    action: "{$type->auditKey()}.media_uploaded",
                    target: $item,
                    metadata: ['media_asset_id' => $media->id, 'mime_type' => $media->mime_type],
                    text: "Uploaded media for {$type->auditKey()} \"{$type->name($item)}\"",
                    kind: AuditKind::Cms,
                );

                return $item->refresh()->load($type->relations());
            });
        } catch (Throwable $e) {
            Storage::disk($media->disk)->delete($media->path);
            $media->forceDelete();

            throw $e;
        }
    }
}
