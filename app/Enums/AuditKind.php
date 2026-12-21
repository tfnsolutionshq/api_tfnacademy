<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Activity-feed category of an audit record (admin spec section 14).
 */
enum AuditKind: string
{
    case Request = 'request';
    case Payment = 'payment';
    case Admissions = 'admissions';
    case Cohort = 'cohort';
    case People = 'people';
    case Certificate = 'certificate';
    case Hub = 'hub';
    case Cms = 'cms';
    case Classroom = 'classroom';
    case System = 'system';

    /**
     * Action prefixes (the part before the first dot) that belong to each kind.
     *
     * @return list<string>
     */
    public function prefixes(): array
    {
        return match ($this) {
            self::Request => ['request', 'contact', 'consultation', 'corporate', 'kids', 'career'],
            self::Payment => ['payment', 'payments', 'promo', 'discount'],
            self::Admissions => ['application', 'scholarship', 'enrolment', 'waitlist'],
            self::Cohort => ['cohort', 'programme', 'session'],
            self::People => ['user', 'staff', 'role', 'permission', 'student', 'facilitator'],
            self::Certificate => ['certificate'],
            self::Hub => ['hub'],
            self::Cms => ['blog', 'talent', 'faq', 'video', 'story', 'testimonial', 'careers'],
            self::Classroom => ['classroom', 'learn', 'assignment', 'schedule'],
            self::System => ['auth', 'setting', 'settings', 'file', 'media', 'notification', 'system'],
        };
    }

    public static function fromAction(string $action): self
    {
        $prefix = explode('.', $action, 2)[0];

        foreach (self::cases() as $kind) {
            if (in_array($prefix, $kind->prefixes(), true)) {
                return $kind;
            }
        }

        return self::System;
    }

    /**
     * Icon hint for the activity feed.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Request => 'inbox',
            self::Payment => 'credit-card',
            self::Admissions => 'user-check',
            self::Cohort => 'calendar',
            self::People => 'users',
            self::Certificate => 'award',
            self::Hub => 'building',
            self::Cms => 'file-text',
            self::Classroom => 'message-square',
            self::System => 'settings',
        };
    }
}
