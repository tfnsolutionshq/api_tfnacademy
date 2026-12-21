<?php

declare(strict_types=1);

namespace App\Http\Requests\Student\Progress;

use App\Actions\Student\Progress\BuildLeaderboard;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Optional `cohort_id` (for a learner in more than one cohort) and `top` (how many to list, 1 to 50, default 10).
 */
class LeaderboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cohort_id' => ['sometimes', 'uuid'],
            'top' => ['sometimes', 'integer', 'min:1', 'max:'.BuildLeaderboard::MAX_TOP],
        ];
    }
}
