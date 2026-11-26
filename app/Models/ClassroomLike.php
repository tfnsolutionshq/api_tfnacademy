<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ClassroomLikeFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One user's like of a classroom post. Written by the learner side, which is not built yet.
 */
class ClassroomLike extends Model
{
    /** @use HasFactory<ClassroomLikeFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['classroom_post_id', 'user_id'];
}
