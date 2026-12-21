<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $user_id
 * @property int $current_streak
 * @property int $longest_streak
 * @property CarbonInterface|null $last_activity_date
 * @property CarbonInterface|null $reached_seven_on
 */
class StudentStreak extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'current_streak', 'longest_streak', 'last_activity_date', 'reached_seven_on'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_streak' => 'integer',
            'longest_streak' => 'integer',
            'last_activity_date' => 'date',
            'reached_seven_on' => 'date',
        ];
    }
}
