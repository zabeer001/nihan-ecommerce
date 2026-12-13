<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->softDeletes());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::findOrCreate('orders.delete', 'api');
        foreach (Role::where('guard_name', 'api')->whereIn('name', config('rbac.administrators'))->get() as $role) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'orders.delete')->where('guard_name', 'api')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::table('orders', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
