<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CertificateStatus;
use Carbon\CarbonInterface;
use Database\Factories\CertificateFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Issued graduate certificate verifiable by public number lookup.
 *
 * @property string $id
 * @property string $number
 * @property string $holder_name
 * @property string $programme_id
 * @property string $level
 * @property CarbonInterface $issued_at
 * @property CertificateStatus $status
 * @property CarbonInterface|null $revoked_at
 * @property string|null $revoke_reason
 * @property string|null $enrolment_id
 * @property string|null $active_enrolment_id
 * @property string|null $issued_by
 * @property string|null $revoked_by
 * @property string|null $reissued_from_id
 * @property string|null $pdf_path
 */
class Certificate extends Model
{
    /** @use HasFactory<CertificateFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'number',
        'holder_name',
        'programme_id',
        'level',
        'issued_at',
        'status',
        'revoked_at',
        'revoke_reason',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'revoke_reason',
        'pdf_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
            'status' => CertificateStatus::class,
        ];
    }

    /**
     * Always store certificate numbers trimmed and uppercase.
     *
     * @return Attribute<string, string>
     */
    protected function number(): Attribute
    {
        return Attribute::make(
            set: static fn (string $value): string => strtoupper(trim($value)),
        );
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }
}
