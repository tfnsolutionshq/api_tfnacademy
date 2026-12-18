<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The one state the student front end switches on. Derived on the server from the account and its enrolments, never
 * stored. Deactivated accounts never get this far (the `active` middleware answers 403 first).
 *
 * Order of precedence: password_change_required, active, awaiting_allocation, awaiting_payment, completed, none.
 */
enum StudentHomeState: string
{
    case PasswordChangeRequired = 'password_change_required';
    case Active = 'active';
    case AwaitingAllocation = 'awaiting_allocation';
    case AwaitingPayment = 'awaiting_payment';
    case Completed = 'completed';
    case None = 'none';
}
