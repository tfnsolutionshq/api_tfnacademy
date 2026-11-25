<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Programmes;

use App\Models\Programme;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProgrammeRequest extends FormRequest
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
        $programme = $this->route('programme');

        return ProgrammeRules::details($programme instanceof Programme ? $programme : null);
    }
}
