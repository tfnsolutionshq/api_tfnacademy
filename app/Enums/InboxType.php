<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Inbox request types (admin spec section 7), with the existing permissions and source statuses each one uses.
 */
enum InboxType: string
{
    case Application = 'application';
    case Scholarship = 'scholarship';
    case Consultation = 'consultation';
    case Proposal = 'proposal';
    case Contact = 'contact';
    case Career = 'career';
    case Hub = 'hub';
    case Kids = 'kids';

    /**
     * Actions this type allows, each with the permission it needs.
     *
     * @return array<string, string> action value => permission
     */
    public function actions(): array
    {
        return match ($this) {
            self::Application => ['approve' => 'applications.change-status', 'decline' => 'applications.change-status'],
            self::Scholarship => ['send-test' => 'scholarship-applications.review', 'decline' => 'scholarship-applications.decide'],
            self::Consultation => ['mark-proposal-sent' => 'consultations.update'],
            self::Proposal => ['mark-proposal-sent' => 'corporate-requests.update'],
            self::Contact => ['mark-replied' => 'contact-messages.reply'],
            self::Career => ['shortlist' => 'career-applications.update', 'reject' => 'career-applications.update'],
            self::Hub => ['confirm' => 'hub-bookings.confirm', 'decline' => 'hub-bookings.cancel'],
            self::Kids => ['waitlist' => 'kids-registrations.update'],
        };
    }

    /**
     * Source statuses from which an action may be taken.
     *
     * @return list<string>
     */
    public function allowedFrom(InboxAction $action): array
    {
        return match ($this) {
            self::Application => $action === InboxAction::Approve
                ? ['submitted', 'under_review']
                : ['submitted', 'under_review', 'awaiting_payment'],
            self::Scholarship => $action === InboxAction::SendTest
                ? ['submitted', 'under_review']
                : ['submitted', 'under_review', 'assessment_pending', 'assessed'],
            self::Consultation => ['new', 'contacted', 'matched'],
            self::Proposal => ['new', 'contacted'],
            self::Contact => ['new', 'in_progress'],
            self::Career => $action === InboxAction::Shortlist ? ['new', 'reviewed'] : ['new', 'reviewed', 'shortlisted'],
            self::Hub => ['requested'],
            self::Kids => ['new', 'contacted'],
        };
    }

    /**
     * The inbox status that matches a source record's status.
     */
    public function statusFor(string $sourceStatus): InboxStatus
    {
        $new = $this === self::Hub ? ['requested'] : ($this === self::Application || $this === self::Scholarship ? ['draft', 'submitted'] : ['new']);

        $inProgress = match ($this) {
            self::Application => ['under_review'],
            self::Scholarship => ['under_review', 'assessment_pending', 'assessed'],
            self::Consultation => ['contacted', 'matched'],
            self::Proposal, self::Kids => ['contacted'],
            self::Contact => ['in_progress'],
            self::Career => ['reviewed', 'shortlisted'],
            self::Hub => [],
        };

        return match (true) {
            in_array($sourceStatus, $new, true) => InboxStatus::New,
            in_array($sourceStatus, $inProgress, true) => InboxStatus::InProgress,
            default => InboxStatus::Resolved,
        };
    }

    public function viewAnyPermission(): string
    {
        return $this->resource().'.view-any';
    }

    public function viewPermission(): string
    {
        return $this->resource().'.view';
    }

    /**
     * Needed to change the inbox status or add a note.
     */
    public function updatePermission(): string
    {
        return $this->resource().'.'.match ($this) {
            self::Scholarship => 'review',
            self::Contact => 'reply',
            self::Hub => 'confirm',
            default => 'update',
        };
    }

    public function assignPermission(): string
    {
        return match ($this) {
            self::Consultation, self::Proposal => $this->resource().'.assign',
            default => $this->updatePermission(),
        };
    }

    private function resource(): string
    {
        return match ($this) {
            self::Application => 'applications',
            self::Scholarship => 'scholarship-applications',
            self::Consultation => 'consultations',
            self::Proposal => 'corporate-requests',
            self::Contact => 'contact-messages',
            self::Career => 'career-applications',
            self::Hub => 'hub-bookings',
            self::Kids => 'kids-registrations',
        };
    }
}
