<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BlogPost;
use App\Models\User;

class BlogPostPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('blog.view-any');
    }

    public function view(User $user, BlogPost $blogPost): bool
    {
        return $user->can('blog.view-any');
    }

    public function create(User $user): bool
    {
        return $user->can('blog.create');
    }

    public function update(User $user, BlogPost $blogPost): bool
    {
        return $user->can('blog.update');
    }

    public function delete(User $user, BlogPost $blogPost): bool
    {
        return $user->can('blog.delete');
    }

    public function publish(User $user, BlogPost $blogPost): bool
    {
        return $user->can('blog.publish');
    }
}
