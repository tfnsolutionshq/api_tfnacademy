<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The locked counter behind certificate numbers.
 *
 * @property string $name
 * @property int $last_number
 */
class CertificateSequence extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'last_number'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_number' => 'integer'];
    }
}
