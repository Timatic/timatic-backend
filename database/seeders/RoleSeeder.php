<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAdminRole();
        $this->seedFinanceRole();
        $this->seedAccountManagerRole();
        $this->seedEmployeeRole();
        $this->seedTeamLeadRole();
    }

    private function seedAdminRole(): void
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::where('guard_name', 'web')->get());
    }

    private function seedFinanceRole(): void
    {
        $role = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        $role->syncPermissions([
            'user',
            'entries.read',
            'entries.create',
            'entries.update_from_others',
            'entries.update_from_previous_month',
            'entries.mark-as-invoiced',
            'budgets.read',
            'plans.read',
        ]);
    }

    private function seedAccountManagerRole(): void
    {
        $role = Role::firstOrCreate(['name' => 'account_manager', 'guard_name' => 'web']);
        $role->syncPermissions([
            'user',
            'budgets.create',
            'budgets.update',
            'budgets.read',
            'plans.read',
            'plans.update',
        ]);
    }

    private function seedEmployeeRole(): void
    {
        $role = Role::firstOrCreate(['name' => 'employee', 'guard_name' => 'web']);
        $role->syncPermissions([
            'user',
            'entries.read',
            'entries.create',
            'events.create',
            'events.read',
            'entry-suggestions.read',
            'entry-suggestions.delete',
            'budgets.read',
            'budget-types.read',
            'overtimes.read',
            'customers.read',
            'teams.read',
            'users.read',
            'tracked-domains.read',
            'tracked-domains.create',
            'plans.read',
        ]);
    }

    private function seedTeamLeadRole(): void
    {
        $role = Role::firstOrCreate(['name' => 'team_lead', 'guard_name' => 'web']);
        $role->syncPermissions([
            'user',
            'overtimes.approve',
            'plans.read',
            'plans.update',
        ]);
    }
}
