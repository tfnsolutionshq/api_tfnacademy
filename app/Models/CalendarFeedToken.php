<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A learner's subscription-feed secret, stored only as a hash. The secret itself is shown once, when it is made.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property CarbonInterface|null $last_used_at
 */
class CalendarFeedToken extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'token_hash', 'last_used_at'];

    /**
     * @var list<string>
     */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
