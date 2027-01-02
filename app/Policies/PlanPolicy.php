<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Plan;
use Illuminate\Contracts\Auth\Access\Authorizable;

class PlanPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('plans.read');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('plans.update');
    }

    public function update(Authorizable $user, Plan $plan): bool
    {
        return $user->can('plans.update');
    }

    public function delete(Authorizable $user, Plan $plan): bool
    {
        return $user->can('plans.update');
    }
}
