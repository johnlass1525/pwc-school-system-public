<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biometric_enrollments', function (Blueprint $table): void {
            $table->boolean('fingerprint_bypass')->default(false);
        });

        Schema::table('biometric_punches', function (Blueprint $table): void {
            $table->boolean('fingerprint_bypassed')->default(false);
        });

        $permission = Permission::findOrCreate('page.hr.fingerprint_bypass', 'web');
        Role::query()->where('name', 'hr_officer')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Schema::table('biometric_punches', function (Blueprint $table): void {
            $table->dropColumn('fingerprint_bypassed');
        });

        Schema::table('biometric_enrollments', function (Blueprint $table): void {
            $table->dropColumn('fingerprint_bypass');
        });
    }
};
