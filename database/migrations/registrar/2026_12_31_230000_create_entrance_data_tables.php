<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Entrance Data: each student's schools attended, admission date, documents presented and Form 17 data,
 * plus the admission requirements (documents) set per department, course and school year of entry. The page is opened
 * by whoever opens Old Student Data Mgmt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('department', 20)->nullable();
            $table->foreignId('program_id')->nullable()->constrained();
            $table->foreignId('school_year_id')->nullable()->constrained();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('student_entrance_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('elementary_school')->nullable();
            $table->string('secondary_school')->nullable();
            $table->string('college_school')->nullable();
            $table->date('admission_date')->nullable();
            $table->json('documents_presented')->nullable();
            $table->text('remarks')->nullable();
            $table->string('primary_school')->nullable();
            $table->unsignedSmallInteger('primary_from')->nullable();
            $table->unsignedSmallInteger('primary_to')->nullable();
            $table->string('intermediate_school')->nullable();
            $table->unsignedSmallInteger('intermediate_from')->nullable();
            $table->unsignedSmallInteger('intermediate_to')->nullable();
            $table->unsignedSmallInteger('secondary_from')->nullable();
            $table->unsignedSmallInteger('secondary_to')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::findOrCreate(PageAccess::permission('registrar.entrance_data'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.old_student_data'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('student_entrance_data');
        Schema::dropIfExists('admission_requirements');
    }
};
