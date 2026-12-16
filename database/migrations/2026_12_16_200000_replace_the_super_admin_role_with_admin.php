<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $superAdmin = Role::query()->where('guard_name', 'web')->where('name', 'super_admin')->first();

        if ($superAdmin === null) {
            return;
        }

        $admin = Role::findOrCreate('admin', 'web');
        $admin->givePermissionTo(Permission::query()->where('guard_name', 'web')->get());

        User::role($superAdmin)->get()->each(fn (User $user) => $user->assignRole($admin));
        $superAdmin->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
