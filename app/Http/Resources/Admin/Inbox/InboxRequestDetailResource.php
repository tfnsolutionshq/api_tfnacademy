<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Enums\InboxAction;
use App\Models\Application;
use App\Models\Enrolment;
use App\Models\RequestNote;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;

/**
 * A request with its submitted details, notes, available actions and linked enrolment / award.
 */
class InboxRequestDetailResource extends InboxRequestResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $source = $this->source;
        $sourceStatus = $this->sourceStatus();
        $payload = $this->payload;

        if (isset($payload['total_kobo'])) {
            $payload['total'] = Money::fromKobo((int) $payload['total_kobo'])->nairaString();
        }

        // Only career payloads carry `has_cv`. The link needs the same bearer token as this response.
        if (($payload['has_cv'] ?? false) === true) {
            $payload = [];

            foreach ($this->payload as $key => $value) {
                $payload[$key] = $value;

                if ($key === 'has_cv') {
                    $payload['cv_url'] = route('admin.requests.cv', ['inboxRequest' => $this->id]);
                }
            }
        }

        $user = $request->user();
        $available = [];

        foreach ($this->type->actions() as $action => $permission) {
            $enum = InboxAction::from($action);

            if ($user instanceof User && $user->can($permission) && in_array($sourceStatus, $this->type->allowedFrom($enum), true)) {
                $available[] = $action;
            }
        }

        return [
            ...parent::toArray($request),
            'payload' => $payload,
            'source_id' => $this->source_id,
            'source_status' => $sourceStatus,
            'available_actions' => $available,
            'enrolment' => $source instanceof Application ? $this->enrolment($source) : null,
            'award' => $source instanceof Application ? $this->award($source) : null,
            'notes' => $this->notes->sortBy([['created_at', 'asc'], ['id', 'asc']])->values()
                ->map(fn (RequestNote $note): array => (new RequestNoteResource($note))->toArray($request))->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function enrolment(Application $application): ?array
    {
        $enrolment = Enrolment::query()->with('cohort')->where('application_id', $application->id)->first();

        return $enrolment === null ? null : [
            'id' => $enrolment->id,
            'status' => $enrolment->status->value,
            'cohort_id' => $enrolment->cohort_id,
            'cohort_name' => $enrolment->cohort?->name,
        ];
    }

    /**
     * Financial circumstances and the supporting document are only flagged here, never copied out.
     *
     * @return array<string, mixed>|null
     */
    private function award(Application $application): ?array
    {
        $application->loadMissing('scholarshipDetail');
        $detail = $application->scholarshipDetail;

        return $detail === null ? null : [
            'motivation' => $detail->motivation,
            'supporting_info' => $detail->supporting_info,
            'has_financial_circumstances' => $detail->financial_circumstances !== null,
            'has_document' => $detail->document_path !== null,
            'test_score' => $detail->test_score,
            'test_pass_mark' => $detail->test_pass_mark,
            'decision' => $detail->decision->value,
            'decided_at' => $this->iso($detail->decided_at),
            'awarded_percent' => $detail->awarded_percent,
            ...($detail->awarded_value_kobo !== null ? $this->money('awarded_value', $detail->awarded_value_kobo) : []),
        ];
    }
}
