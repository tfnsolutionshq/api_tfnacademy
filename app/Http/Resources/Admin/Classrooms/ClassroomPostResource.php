<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Classrooms;

use App\Http\Resources\Admin\AdminResource;
use App\Http\Resources\Admin\MediaAssetResource;
use App\Models\ClassroomPost;
use Illuminate\Http\Request;

/**
 * @mixin ClassroomPost
 */
class ClassroomPostResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cohort_id' => $this->cohort_id,
            'parent_id' => $this->parent_id,
            'type' => $this->type->value,
            'body' => $this->body,
            'author' => $this->author !== null ? ['id' => $this->author->id, 'name' => $this->author->name] : null,
            'posted_as_admin' => $this->posted_as_admin,
            'label' => $this->posted_as_admin ? 'Admin' : null,
            'attachment' => $this->attachment !== null ? (new MediaAssetResource($this->attachment))->resolve($request) : null,
            'pinned' => $this->pinned_at !== null,
            'pinned_at' => $this->iso($this->pinned_at),
            'removed' => $this->removed_at !== null,
            'removed_at' => $this->iso($this->removed_at),
            'remove_reason' => $this->remove_reason,
            'replies_count' => (int) $this->resource->getAttribute('replies_count'),
            'likes_count' => (int) $this->resource->getAttribute('likes_count'),
            'liked_by_me' => (bool) $this->resource->getAttribute('liked_by_me'),
            'created_at' => $this->iso($this->resource->created_at),
        ];
    }
}
