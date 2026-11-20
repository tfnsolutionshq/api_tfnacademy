<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BlogCategory;
use App\Models\User;

class BlogCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('blog-categories.manage') || $user->can('blog.view-any');
    }

    public function create(User $user): bool
    {
        return $user->can('blog-categories.manage');
    }

    public function update(User $user, BlogCategory $blogCategory): bool
    {
        return $user->can('blog-categories.manage');
    }

    public function delete(User $user, BlogCategory $blogCategory): bool
    {
        return $user->can('blog-categories.manage');
    }
}
