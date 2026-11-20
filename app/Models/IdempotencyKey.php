<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores idempotency replay responses for mutating POST endpoints.
 *
 * @property string $id
 * @property string $key
 * @property string $route
 * @property string $request_hash
 * @property int $response_status
 * @property array<string, mixed> $response_body
 * @property CarbonInterface $expires_at
 */
class IdempotencyKey extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'route',
        'request_hash',
        'response_status',
        'response_body',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response_status' => 'integer',
            'response_body' => 'array',
            'expires_at' => 'datetime',
        ];
    }
}
