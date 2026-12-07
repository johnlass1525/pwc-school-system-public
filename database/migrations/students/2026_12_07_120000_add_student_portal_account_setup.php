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
        Schema::table('students', function (Blueprint $table): void {
            $table->string('portal_username', 40)->nullable()->unique();
            $table->boolean('portal_requires_setup')->default(false);
            $table->string('portal_setup_code_hash', 64)->nullable();
            $table->unsignedInteger('portal_failed_attempts')->default(0);
        });

        $permission = Permission::findOrCreate('page.accounts.student_password', 'web');
        Role::query()->where('name', 'registrar')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'page.accounts.student_password')->where('guard_name', 'web')->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('students', function (Blueprint $table): void {
            $table->dropUnique(['portal_username']);
            $table->dropColumn(['portal_username', 'portal_requires_setup', 'portal_setup_code_hash', 'portal_failed_attempts']);
        });
    }
};
