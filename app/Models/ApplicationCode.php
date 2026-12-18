<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The discount code an applicant saved for their next payment. Saving it does not count as a use.
 *
 * @property string $id
 * @property string $application_id
 * @property string|null $promo_code_id
 * @property CarbonInterface $updated_at
 */
class ApplicationCode extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['application_id', 'promo_code_id'];

    /**
     * @return BelongsTo<PromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }
}
