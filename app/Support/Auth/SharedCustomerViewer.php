<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Models\Customer;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Access\Authorizable;

class SharedCustomerViewer extends GenericUser implements Authorizable
{
    public function __construct(public readonly Customer $customer)
    {
        parent::__construct(['id' => 'share-token:'.$customer->id]);
    }

    /**
     * @param  iterable<string>|string  $abilities
     * @param  array<mixed>|mixed  $arguments
     */
    public function can($abilities, $arguments = []): bool
    {
        return $abilities === 'budgets.read';
    }

    /**
     * Filament Shield's super admin gate asks every principal for its role.
     */
    public function hasRole(string $role): bool
    {
        return false;
    }
}
