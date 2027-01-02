<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate('plans.read', 'web');
        Permission::findOrCreate('plans.update', 'web');

        Role::query()->where('guard_name', 'web')->each(fn (Role $role) => $role->givePermissionTo('plans.read'));

        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['admin', 'account_manager', 'team_lead'])
            ->each(fn (Role $role) => $role->givePermissionTo('plans.update'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
