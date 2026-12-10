<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Subject Units Creditation: subjects of a student's curriculum credited from studies elsewhere
 * (transferees, shiftees, second coursers), with the subject taken there, its grade and the units credited. The
 * checklist counts a credited subject as passed. The page is opened by whoever opens Old Student Data Mgmt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_creditations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained();
            $table->string('taken_at')->nullable();
            $table->string('taken_code', 30)->nullable();
            $table->string('taken_title')->nullable();
            $table->decimal('grade', 5, 2)->nullable();
            $table->decimal('units_credited', 4, 1);
            $table->date('credited_on');
            $table->string('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['student_id', 'subject_id']);
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::findOrCreate(PageAccess::permission('registrar.subject_units_creditation'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.old_student_data'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_creditations');
    }
};
