<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Scholarships;

use App\Http\Resources\Admin\AdminResource;
use App\Models\Application;
use Illuminate\Http\Request;

/**
 * @mixin Application
 */
class ScholarshipApplicationResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $detail = $this->scholarshipDetail;
        $passMark = $detail?->test_pass_mark;
        $score = $detail?->test_score;
        $testPassed = ($score !== null && $passMark !== null) ? ($score >= $passMark) : null;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'dob' => $this->dob?->toDateString(),
            'guardian_name' => $this->guardian_name,
            'guardian_phone' => $this->guardian_phone,
            'programme_id' => $this->programme_id,
            'programme_name' => $this->programme?->name,
            'cohort_id' => $this->cohort_id,
            'cohort_name' => $this->cohort?->name,
            'scholarship_id' => $this->scholarship_id,
            'scholarship_name' => $this->scholarship?->name,
            'scholarship_percent' => $this->scholarship?->percent,
            'submitted_at' => $this->iso($this->submitted_at),
            'detail' => $detail !== null ? [
                'motivation' => $detail->motivation,
                'supporting_info' => $detail->supporting_info,
                'test_link_sent_at' => $this->iso($detail->test_link_sent_at),
                'test_recorded_at' => $this->iso($detail->test_recorded_at),
                'test_score' => $detail->test_score,
                'test_pass_mark' => $detail->test_pass_mark,
                'test_passed' => $testPassed,
                'awarded_percent' => $detail->awarded_percent,
                ...$this->money('awarded_value', (int) ($detail->awarded_value_kobo ?? 0)),
                'decision' => $detail->decision->value,
                'decided_at' => $this->iso($detail->decided_at),
                'decision_note' => $detail->decision_note,
            ] : null,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
