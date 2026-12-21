<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\QuizQuestionFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A multiple-choice question of a quiz item: one correct option among two to six.
 *
 * @property string $id
 * @property string $module_item_id
 * @property string $prompt
 * @property list<string> $options
 * @property int $correct_index
 * @property string|null $explanation
 * @property int $sort_order
 */
class QuizQuestion extends Model
{
    /** @use HasFactory<QuizQuestionFactory> */
    use HasFactory, HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = ['module_item_id', 'prompt', 'options', 'correct_index', 'explanation', 'sort_order'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['options' => 'array', 'correct_index' => 'integer', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<ModuleItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ModuleItem::class, 'module_item_id');
    }
}
