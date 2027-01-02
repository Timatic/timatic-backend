<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    /**
     * @var array<int, string>
     */
    private array $permissions = [
        'user',
        'entries.update_from_others',
        'entries.read',
        'entries.create',
        'entries.mark-as-invoiced',
        'events.create',
        'events.read',
        'overtimes.read',
        'users.impersonate',
        'budgets.create',
        'budgets.update',
        'corrections.create',
        'corrections.update',
        'entries.create_for_others',
        'entries.update_from_previous_month',
        'overtimes.approve',
        'budgets.read',
        'budget-types.read',
        'budget-types.create',
        'budget-types.update',
        'plans.read',
        'plans.update',
        'customers.read',
        'customers.create',
        'customers.update',
        'customers.delete',
        'entry-suggestions.read',
        'entry-suggestions.delete',
        'teams.read',
        'teams.create',
        'teams.update',
        'teams.delete',
        'users.read',
        'overtimes.mark-as-exported',
        'users.create',
        'users.update',
        'users.delete',
        'permissions.read',
        'permissions.create',
        'roles.read',
        'roles.create',
        'roles.update',
        'roles.delete',
        'tracked-domains.read',
        'tracked-domains.create',
        'tracked-domains.delete',
        'admin_panel.access',
        'integrations.read',
        'integrations.create',
        'integrations.update',
        'integrations.delete',
        'integrations.restore',
        'integrations.force-delete',
        'integrations.replicate',
        'integrations.reorder',
    ];

    public function run(): void
    {
        Permission::unguard();

        foreach ($this->permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        Permission::reguard();
    }
}
