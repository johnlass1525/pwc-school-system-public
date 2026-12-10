<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Transferee Info Maintenance: a transferee's previous school address, last year level attended, reason
 * for transferring and when the honorable dismissal (transfer credentials) and the transcript of records / Form 137
 * were received. The school, school year and course come from the student's school record. The page is opened by
 * whoever opens Old Student Data Mgmt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transferee_infos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('school_address')->nullable();
            $table->string('last_year_level', 60)->nullable();
            $table->string('transfer_reason')->nullable();
            $table->date('honorable_dismissal_on')->nullable();
            $table->date('records_received_on')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $permission = Permission::findOrCreate(PageAccess::permission('registrar.transferee_info'), 'web');
        Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.old_student_data'))->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permission));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('transferee_infos');
    }
};
