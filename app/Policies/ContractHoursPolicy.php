<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ContractHours;
use Illuminate\Contracts\Auth\Access\Authorizable;

class ContractHoursPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('plans.read') || $user->can('users.update');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('users.update');
    }

    public function update(Authorizable $user, ContractHours $contractHours): bool
    {
        return $user->can('users.update');
    }

    public function delete(Authorizable $user, ContractHours $contractHours): bool
    {
        return $user->can('users.update');
    }
}
