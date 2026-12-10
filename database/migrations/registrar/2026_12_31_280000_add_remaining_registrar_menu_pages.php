<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The rest of the Registrar menu: accredited schools, transcript (TOR) remarks, ID validation of enrollments and the
 * registrar's messages to students; plus the page permissions of every remaining Registrar page, opened by whoever
 * opens Issued documents.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const PAGES = [
        'registrar.second_course_info', 'registrar.residency_status', 'registrar.top_students', 'registrar.schools_accredited',
        'registrar.multiple_remarks', 'registrar.id_validation', 'registrar.message_system', 'registrar.ched_enrolment_billing',
        'registrar.tesda_reports', 'registrar.promotional_report', 'registrar.candidates_records', 'registrar.candidates_tor',
        'registrar.official_tor', 'registrar.students_per_grade_status', 'registrar.grade_encoding_status', 'registrar.students_info',
        'registrar.student_admission', 'registrar.copy_requirements', 'registrar.admission_requirements_report',
    ];

    public function up(): void
    {
        Schema::create('accredited_schools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('school_type', 20)->nullable();
            $table->string('accreditation')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('transcript_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('remarks');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->timestamp('id_validated_at')->nullable()->after('status');
            $table->foreignId('id_validated_by')->nullable()->after('id_validated_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('registrar_messages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->string('department', 20)->nullable();
            $table->foreignId('program_id')->nullable()->constrained();
            $table->foreignId('grade_level_id')->nullable()->constrained();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $roles = Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.issued_documents'))->get();
        foreach (self::PAGES as $page) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            $roles->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('registrar_messages');
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_validated_by');
            $table->dropColumn('id_validated_at');
        });
        Schema::dropIfExists('transcript_remarks');
        Schema::dropIfExists('accredited_schools');
    }
};
