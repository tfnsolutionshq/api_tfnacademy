<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The reports of admin spec section 13.
 */
enum ReportType: string
{
    case Conversion = 'conversion';
    case Completion = 'completion';
    case Attendance = 'attendance';
    case HubOccupancy = 'hub-occupancy';
    case AdmissionsFunnel = 'admissions-funnel';
    case Revenue = 'revenue';
    case ApplicantSources = 'applicant-sources';
    case LearnersByProgramme = 'learners-by-programme';
    case CohortHealth = 'cohort-health';
}
