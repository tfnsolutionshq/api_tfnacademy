<?php

declare(strict_types=1);

namespace App\Http\Requests\Programmes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecommendProgrammesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $interest = $this->input('interest');
        if (is_string($interest)) {
            $this->merge(['interest' => strtolower(trim($interest))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var list<string> $validInterests */
        $validInterests = array_keys((array) config('recommender.interest_map', []));

        return [
            'interest' => ['required', 'string', Rule::in($validInterests)],
            'technical_level' => ['required', 'integer', 'between:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'interest.required' => 'Choose an area of interest.',
            'interest.in' => 'Choose one of the supported interest areas.',
            'technical_level.required' => 'Choose your preferred technical level.',
            'technical_level.integer' => 'Technical level must be 0 (creative/people), 1 (mixed), or 2 (very technical).',
            'technical_level.between' => 'Technical level must be between 0 and 2.',
        ];
    }
}
