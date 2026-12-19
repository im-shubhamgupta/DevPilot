<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * Version 1: every project member has the same rights; admins can access every project.
 */
class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $user->is_admin || $project->hasMember($user);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Project $project): bool
    {
        return $this->view($user, $project);
    }
}
