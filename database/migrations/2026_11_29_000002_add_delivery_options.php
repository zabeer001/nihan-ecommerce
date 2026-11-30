<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('storefront_settings', fn (Blueprint $table) => $table->json('delivery_options')->nullable());
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('delivery_option_id')->nullable();
            $table->string('delivery_option_name')->nullable();
        });
        $permission = Permission::findOrCreate('delivery.manage', 'api');
        foreach (Role::where('guard_name', 'api')->whereIn('name', ['admin', 'superadmin'])->get() as $role) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('storefront_settings', fn (Blueprint $table) => $table->dropColumn('delivery_options'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['delivery_option_id', 'delivery_option_name']));
        Permission::where('name', 'delivery.manage')->where('guard_name', 'api')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
