<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ContactMessage;
use App\Models\User;

class ContactMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('contact-messages.view-any');
    }

    public function view(User $user, ContactMessage $message): bool
    {
        return $user->can('contact-messages.view');
    }

    public function reply(User $user, ContactMessage $message): bool
    {
        return $user->can('contact-messages.reply');
    }

    public function delete(User $user, ContactMessage $message): bool
    {
        return $user->can('contact-messages.delete');
    }
}
