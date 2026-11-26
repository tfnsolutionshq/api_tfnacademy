<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Reports;

use App\Actions\Admin\Reports\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReportRequest extends FormRequest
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
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Occupancy walks day by day, so its range is capped.
                if ($this->route('report') !== 'hub-occupancy' || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $period = $this->period();
                $from = $period->from;
                $to = $period->to ?? CarbonImmutable::now(ReportPeriod::timezone());

                if ($from !== null && $from->diffInDays($to) > 366) {
                    $validator->errors()->add('from', 'Choose a range of one year or less.');
                }
            },
        ];
    }

    public function period(): ReportPeriod
    {
        $from = $this->input('from');
        $to = $this->input('to');

        return ReportPeriod::fromDates(
            is_string($from) && $from !== '' ? $from : null,
            is_string($to) && $to !== '' ? $to : null,
        );
    }
}
