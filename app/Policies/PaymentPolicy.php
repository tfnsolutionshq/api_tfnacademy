<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payments.view-any');
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->can('payments.view');
    }

    public function confirmTransfer(User $user, Payment $payment): bool
    {
        return $user->can('payments.confirm-transfer');
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->can('payments.refund');
    }

    public function export(User $user): bool
    {
        return $user->can('payments.export');
    }

    public function viewReceipt(User $user, Payment $payment): bool
    {
        return $user->can('payments.view-receipt');
    }
}
