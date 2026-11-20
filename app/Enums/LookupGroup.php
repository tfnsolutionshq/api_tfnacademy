<?php

declare(strict_types=1);

namespace App\Enums;

enum LookupGroup: string
{
    case States = 'states';
    case Genders = 'genders';
    case EducationLevels = 'education_levels';
    case CurrentStatuses = 'current_statuses';
    case HeardAboutOptions = 'heard_about_options';
    case StartingPoints = 'starting_points';
    case TrainingEnvironments = 'training_environments';
    case ContactTopics = 'contact_topics';
    case EngagementTypes = 'engagement_types';
    case KidsAgeGroups = 'kids_age_groups';
    case BudgetRanges = 'budget_ranges';
}
