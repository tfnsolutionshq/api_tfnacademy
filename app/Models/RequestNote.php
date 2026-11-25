<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Internal staff note on an inbox request. Never shown to the public.
 *
 * @property string $id
 * @property string $inbox_request_id
 * @property string|null $author_id
 * @property string $body
 * @property CarbonInterface|null $created_at
 */
class RequestNote extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'inbox_request_id',
        'author_id',
        'body',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
