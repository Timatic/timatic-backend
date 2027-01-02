<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmploymentHours;
use Illuminate\Contracts\Auth\Access\Authorizable;

class EmploymentHoursPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('plans.read') || $user->can('users.update');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('users.update');
    }

    public function update(Authorizable $user, EmploymentHours $employmentHours): bool
    {
        return $user->can('users.update');
    }

    public function delete(Authorizable $user, EmploymentHours $employmentHours): bool
    {
        return $user->can('users.update');
    }
}
