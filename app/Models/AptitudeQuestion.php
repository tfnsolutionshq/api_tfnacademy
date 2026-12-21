<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AptitudeQuestionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A multiple-choice question of the scholarship aptitude test: one correct option among two to six.
 *
 * @property string $id
 * @property string $prompt
 * @property list<string> $options
 * @property int $correct_index
 * @property int $sort_order
 */
class AptitudeQuestion extends Model
{
    /** @use HasFactory<AptitudeQuestionFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['prompt', 'options', 'correct_index', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['options' => 'array', 'correct_index' => 'integer', 'sort_order' => 'integer'];
    }
}
