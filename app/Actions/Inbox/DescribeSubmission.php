<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\ApplicationType;
use App\Enums\InboxType;
use App\Models\Application;
use App\Models\CareerApplication;
use App\Models\ConsultationRequest;
use App\Models\ContactMessage;
use App\Models\CorporateRequest;
use App\Models\HubBooking;
use App\Models\KidsRegistration;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Turns a form's record into the inbox summary. The payload is a whitelist: financial circumstances,
 * files, consent IP and tokens are never copied out of the original record.
 */
final class DescribeSubmission
{
    /**
     * Models fed by a public form.
     *
     * @var list<class-string<Model>>
     */
    public const SOURCES = [
        Application::class,
        KidsRegistration::class,
        ContactMessage::class,
        CorporateRequest::class,
        ConsultationRequest::class,
        CareerApplication::class,
        HubBooking::class,
    ];

    /**
     * @return array{type: InboxType, name: string, email: string, phone: string|null, reference: string, subject: string, payload: array<string, mixed>}
     */
    public function handle(Model $source): array
    {
        return match (true) {
            $source instanceof Application => $this->application($source),
            $source instanceof KidsRegistration => $this->kids($source),
            $source instanceof ContactMessage => $this->summary(
                InboxType::Contact,
                $source->name,
                $source->email,
                $source->phone,
                $source->reference,
                $source->topic,
                ['topic' => $source->topic, 'message' => $source->message],
            ),
            $source instanceof CorporateRequest => $this->summary(
                InboxType::Proposal,
                $source->contact_name,
                $source->email,
                $source->phone,
                $source->reference,
                $source->organisation,
                [
                    'organisation' => $source->organisation,
                    'industry' => $source->industry,
                    'team_size' => $source->team_size,
                    'training_areas' => $source->training_areas,
                    'delivery_preference' => $source->delivery_preference->value,
                    'message' => $source->message,
                ],
            ),
            $source instanceof ConsultationRequest => $this->summary(
                InboxType::Consultation,
                $source->name,
                $source->email,
                $source->phone,
                $source->reference,
                $source->company.': '.$source->need,
                [
                    'company' => $source->company,
                    'need' => $source->need,
                    'engagement_type' => $source->engagement_type,
                    'budget_range' => $source->budget_range,
                    'talent_code' => $source->talent_code,
                    'message' => $source->message,
                ],
            ),
            $source instanceof CareerApplication => $this->summary(
                InboxType::Career,
                $source->name,
                $source->email,
                $source->phone,
                $source->reference,
                $source->role_code,
                [
                    'role_code' => $source->role_code,
                    'link' => $source->link,
                    'has_cv' => $source->cv_path !== null,
                    'message' => $source->message,
                ],
            ),
            $source instanceof HubBooking => $this->hub($source),
            default => throw new InvalidArgumentException('Not an inbox source: '.$source::class),
        };
    }

    /**
     * @return array{type: InboxType, name: string, email: string, phone: string|null, reference: string, subject: string, payload: array<string, mixed>}
     */
    private function application(Application $application): array
    {
        $application->loadMissing(['programme', 'scholarship']);
        $isScholarship = $application->type === ApplicationType::Scholarship;
        $programme = $application->programme->name ?? 'Programme';

        return $this->summary(
            $isScholarship ? InboxType::Scholarship : InboxType::Application,
            $application->name,
            $application->email,
            $application->phone,
            $application->reference,
            $isScholarship ? ($application->scholarship->name ?? 'Scholarship').': '.$programme : $programme,
            [
                'programme_id' => $application->programme_id,
                'programme' => $programme,
                'scholarship' => $application->scholarship?->name,
                'starting_point' => $application->starting_point->value,
                'environment' => $application->environment->value,
                'gender' => $application->gender,
                'date_of_birth' => $application->dob?->format('Y-m-d'),
                'guardian_name' => $application->guardian_name,
                'guardian_phone' => $application->guardian_phone,
                'whatsapp' => $application->whatsapp,
                'state' => $application->state,
                'address' => $application->address,
                'education_level' => $application->education_level,
                'current_status' => $application->current_status,
                'heard_about' => $application->heard_about,
            ],
        );
    }

    /**
     * @return array{type: InboxType, name: string, email: string, phone: string|null, reference: string, subject: string, payload: array<string, mixed>}
     */
    private function kids(KidsRegistration $registration): array
    {
        $registration->loadMissing('programme');
        $programme = $registration->programme->name ?? 'Kids programme';

        return $this->summary(
            InboxType::Kids,
            $registration->parent_name,
            $registration->email,
            $registration->phone,
            $registration->reference,
            $programme,
            [
                'programme' => $programme,
                'child_first_name' => $registration->child_first_name,
                'age_group' => $registration->age_group,
            ],
        );
    }

    /**
     * @return array{type: InboxType, name: string, email: string, phone: string|null, reference: string, subject: string, payload: array<string, mixed>}
     */
    private function hub(HubBooking $booking): array
    {
        $booking->loadMissing('space');

        return $this->summary(
            InboxType::Hub,
            $booking->name,
            $booking->email,
            $booking->phone,
            $booking->reference,
            $booking->space->name,
            [
                'space' => $booking->space->name,
                'plan' => $booking->plan->value,
                'units' => $booking->units,
                'guests' => $booking->guests,
                'start_date' => $booking->start_date->format('Y-m-d'),
                'start_time' => $booking->start_time,
                'end_date' => $booking->end_date->format('Y-m-d'),
                'end_time' => $booking->end_time,
                'total_kobo' => $booking->total_kobo,
                'notes' => $booking->notes,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{type: InboxType, name: string, email: string, phone: string|null, reference: string, subject: string, payload: array<string, mixed>}
     */
    private function summary(
        InboxType $type,
        string $name,
        string $email,
        ?string $phone,
        string $reference,
        string $subject,
        array $payload,
    ): array {
        return [
            'type' => $type,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'reference' => $reference,
            'subject' => mb_substr($subject, 0, 255),
            'payload' => $payload,
        ];
    }
}
