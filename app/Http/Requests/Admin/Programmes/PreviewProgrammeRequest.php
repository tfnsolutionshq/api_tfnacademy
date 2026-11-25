<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Http\Requests\Admin\Concerns\ConvertsNairaToKobo;
use App\Models\Programme;
use App\Rules\NairaAmount;
use Illuminate\Foundation\Http\FormRequest;

class PreviewProgrammeRequest extends FormRequest
{
    use ConvertsNairaToKobo;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $programme = $this->route('programme');

        return [
            ...ProgrammeRules::details($programme instanceof Programme ? $programme : null),
            ...ProgrammeRules::certifications(),
            ...ProgrammeRules::levels(),
            'show_price' => ['sometimes', 'required', 'boolean'],
            'price_override' => ['sometimes', 'nullable', new NairaAmount(minNaira: 1)],
            'is_featured' => ['sometimes', 'required', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function edits(): array
    {
        return ProgrammeRules::normalise($this->withKobo(['price_override' => 'price_override_kobo']));
    }
}
