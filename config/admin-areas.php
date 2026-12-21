<?php

declare(strict_types=1);

/**
 * Permission matrix (admin spec section 1): maps each spec "area" to the granular AGENTS.md `resource.action`
 * permissions that make up its read / write / delete levels.
 *
 * - Levels are cumulative: write includes read, delete includes write.
 * - Every permission in the catalogue (except the `admin.access` staff pass, which is managed automatically)
 *   must appear in exactly one area; tests enforce this.
 * - Removing a classroom post keeps the record (moderation), so it sits at write level.
 */
return [
    'programmes' => [
        'label' => 'Programmes',
        'read' => ['programmes.view-any', 'programmes.view'],
        'write' => ['programmes.create', 'programmes.update', 'programmes.publish', 'programme-categories.manage'],
        'delete' => ['programmes.delete'],
    ],
    'cohorts' => [
        'label' => 'Cohorts',
        'read' => ['cohorts.view-any', 'cohorts.view', 'enrolments.view-any', 'sessions.view-any', 'sessions.view'],
        'write' => [
            'cohorts.create', 'cohorts.update', 'cohorts.manage-seats',
            'sessions.create', 'sessions.update', 'sessions.record-attendance',
        ],
        'delete' => ['cohorts.delete', 'sessions.delete'],
    ],
    'admissions' => [
        'label' => 'Admissions',
        'read' => [
            'applications.view-any', 'applications.view', 'applications.export',
            'scholarships.view-any', 'scholarships.view',
            'scholarship-applications.view-any', 'scholarship-applications.view', 'scholarship-applications.export',
            'kids-registrations.view-any', 'kids-registrations.view', 'kids-registrations.export',
        ],
        'write' => [
            'applications.update', 'applications.change-status',
            'scholarships.create', 'scholarships.update',
            'scholarship-applications.review', 'scholarship-applications.decide',
            'kids-registrations.update',
        ],
        'delete' => ['applications.delete', 'scholarships.delete'],
    ],
    'finance' => [
        'label' => 'Finance',
        'read' => [
            'payments.view-any', 'payments.view', 'payments.view-receipt', 'payments.export',
            'promo-codes.view-any',
        ],
        'write' => [
            'payments.confirm-transfer', 'payments.record-cash', 'payments.refund',
            'promo-codes.create', 'promo-codes.update',
        ],
        'delete' => ['promo-codes.delete'],
    ],
    'certificates' => [
        'label' => 'Certificates',
        'read' => ['certificates.view-any', 'certificates.view'],
        'write' => ['certificates.issue', 'certificates.import', 'certificates.assess', 'certificates.manage-rules'],
        'delete' => ['certificates.revoke'],
    ],
    'hub' => [
        'label' => 'TFN Hub',
        'read' => ['hub-bookings.view-any', 'hub-bookings.view', 'hub-bookings.export'],
        'write' => [
            'hub-spaces.manage', 'hub-pricing.manage', 'hub-bookings.confirm', 'hub-bookings.cancel',
            'hub-bookings.create', 'hub-bookings.record-payment',
        ],
        'delete' => [],
    ],
    'website' => [
        'label' => 'Website content',
        'read' => [
            'blog.view-any', 'talent.view-any', 'talent.view', 'careers.view-any', 'media.view-any',
            'testimonials.view-any', 'faqs.view-any', 'videos.view-any',
        ],
        'write' => [
            'blog.create', 'blog.update', 'blog.publish', 'blog-categories.manage',
            'talent.create', 'talent.update', 'talent.publish',
            'careers.create', 'careers.update',
            'testimonials.create', 'testimonials.update', 'testimonials.publish',
            'faqs.create', 'faqs.update', 'faqs.publish',
            'videos.create', 'videos.update', 'videos.publish', 'video-categories.manage',
            'media.upload',
        ],
        'delete' => [
            'blog.delete', 'talent.delete', 'careers.delete', 'media.delete',
            'testimonials.delete', 'faqs.delete', 'videos.delete',
        ],
    ],
    'inbox' => [
        'label' => 'Inbox',
        'read' => [
            'consultations.view-any', 'consultations.view', 'consultations.export',
            'corporate-requests.view-any', 'corporate-requests.view', 'corporate-requests.export',
            'contact-messages.view-any', 'contact-messages.view',
            'career-applications.view-any', 'career-applications.view', 'career-applications.export',
        ],
        'write' => [
            'consultations.update', 'consultations.assign',
            'corporate-requests.update', 'corporate-requests.assign',
            'contact-messages.reply',
            'career-applications.update',
        ],
        'delete' => ['contact-messages.delete'],
    ],
    'classrooms' => [
        'label' => 'Classrooms',
        'read' => ['classrooms.view-any', 'assignments.view-any'],
        'write' => ['classrooms.post', 'classrooms.pin', 'classrooms.remove', 'classrooms.like', 'assignments.grade'],
        'delete' => [],
    ],
    'people' => [
        'label' => 'Students and facilitators',
        'read' => ['students.view-any', 'students.view', 'facilitators.view-any', 'facilitators.view'],
        'write' => ['students.create', 'students.update', 'facilitators.create', 'facilitators.update'],
        'delete' => [],
    ],
    'staff' => [
        'label' => 'Staff accounts',
        'read' => ['users.view-any', 'users.view'],
        'write' => ['users.create', 'users.update', 'users.assign-roles'],
        'delete' => ['users.delete'],
    ],
    'settings' => [
        'label' => 'Settings and roles',
        'read' => ['settings.view', 'roles.view-any', 'roles.view'],
        'write' => ['settings.update', 'integrations.manage', 'roles.create', 'roles.update', 'roles.assign-permissions'],
        'delete' => ['roles.delete'],
    ],
    'reports' => [
        'label' => 'Reports and activity',
        'read' => ['audit-logs.view-any', 'reports.view'],
        'write' => [],
        'delete' => [],
    ],
];
