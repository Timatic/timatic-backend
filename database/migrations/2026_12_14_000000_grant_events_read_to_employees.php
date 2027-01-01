<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Permission::findOrCreate('events.read', 'web');

        Role::query()
            ->where('guard_name', 'web')
            ->whereIn('name', ['admin', 'employee'])
            ->each(fn (Role $role) => $role->givePermissionTo('events.read'));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
