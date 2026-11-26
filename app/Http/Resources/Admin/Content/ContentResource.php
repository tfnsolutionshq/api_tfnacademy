<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Actions\Admin\Content\Types\ContentType;
use App\Enums\ContentCollection;
use App\Http\Resources\Admin\AdminResource;
use App\Http\Resources\Admin\MediaAssetResource;
use App\Models\BlogPost;
use App\Models\CareerRole;
use App\Models\Faq;
use App\Models\TalentProfile;
use App\Models\Testimonial;
use App\Models\Video;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;

/**
 * Any content record: `id`, `status`, the collection's own fields and its uploaded media.
 *
 * @property Model $resource
 */
class ContentResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource;
        $type = ContentType::for(match ($item::class) {
            BlogPost::class => ContentCollection::Blog,
            Testimonial::class => ContentCollection::Stories,
            TalentProfile::class => ContentCollection::Talent,
            CareerRole::class => ContentCollection::Careers,
            Faq::class => ContentCollection::Faqs,
            Video::class => ContentCollection::Videos,
            default => throw new LogicException('Unknown content model.'),
        });

        $data = [
            'id' => $item->getKey(),
            'status' => $type->status($item),
            ...$type->fields($item),
            'created_at' => $item->getAttribute('created_at')?->toIso8601String(),
            'updated_at' => $item->getAttribute('updated_at')?->toIso8601String(),
        ];

        if ($type->collection()->mediaKind() !== null) {
            $media = $item->getRelationValue('mediaAsset');
            // Signed, short-lived link so staff can preview a draft's private file.
            $data['media'] = $media !== null ? (new MediaAssetResource($media))->resolve($request) : null;
        }

        return $data;
    }
}
