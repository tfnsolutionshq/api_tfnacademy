<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CertificationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Industry certification prepared for by one or more programmes.
 */
class Certification extends Model
{
    /** @use HasFactory<CertificationFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
    ];

    /**
     * @return BelongsToMany<Programme, $this>
     */
    public function programmes(): BelongsToMany
    {
        return $this->belongsToMany(Programme::class, 'programme_certification')
            ->withPivot('sort_order');
    }
}
