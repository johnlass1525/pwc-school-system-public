<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Grades: grade sheets (one grading period of one subject of one section) that the registrar verifies
 * before students see them, grade releases per term / department / period, and the log of grade modifications
 * (also INC converted to a failing grade). Grade sheets of grades already encoded start as "Encoded".
 */
return new class extends Migration
{
    /** New Grades pages => the page permission whose holders also get them. */
    private const PAGES = [
        'registrar.grading_system' => 'page.registrar.school_years',
        'registrar.grade_sheets_final_report' => 'page.registrar.encode_grades',
        'registrar.grade_releasing' => 'page.registrar.enrollments',
        'registrar.grade_certification' => 'page.registrar.issued_documents',
        'registrar.grade_sheets_verification' => 'page.registrar.enrollments',
        'registrar.grade_modification' => 'page.registrar.enrollments',
        'registrar.convert_inc' => 'page.registrar.enrollments',
    ];

    public function up(): void
    {
        Schema::create('grade_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained();
            $table->foreignId('section_id')->constrained();
            $table->foreignId('subject_id')->constrained();
            $table->string('period', 20);
            $table->string('status', 20)->default('encoded')->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('return_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['term_id', 'section_id', 'subject_id', 'period']);
        });

        Schema::create('grade_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained();
            $table->string('department', 20);
            $table->string('period', 20);
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at');
            $table->timestamps();

            $table->unique(['term_id', 'department', 'period']);
        });

        Schema::create('grade_modifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_subject_id')->constrained()->cascadeOnDelete();
            $table->string('period', 20); // a grading period, or "final" (INC converted to a failing grade)
            $table->decimal('old_grade', 6, 2)->nullable();
            $table->decimal('new_grade', 6, 2);
            $table->string('reason', 255);
            $table->string('approved_by', 150)->nullable();
            $table->foreignId('modified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Grades already encoded: their sheets start as Encoded (verify them before students see them).
        $classes = DB::table('grades')
            ->join('enrollment_subjects', 'enrollment_subjects.id', '=', 'grades.enrollment_subject_id')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->selectRaw('enrollments.term_id, coalesce(enrollment_subjects.section_id, enrollments.section_id) as section_id, enrollment_subjects.subject_id, grades.period')
            ->whereRaw('coalesce(enrollment_subjects.section_id, enrollments.section_id) is not null')
            ->distinct()
            ->get();
        foreach ($classes as $class) {
            DB::table('grade_sheets')->insertOrIgnore([
                'term_id' => $class->term_id, 'section_id' => $class->section_id, 'subject_id' => $class->subject_id,
                'period' => $class->period, 'status' => 'encoded', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->grantPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_modifications');
        Schema::dropIfExists('grade_releases');
        Schema::dropIfExists('grade_sheets');
    }

    /** registrar.verify_grades for the Registrar role, and the new pages for whoever opens the related pages. */
    private function grantPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        Permission::findOrCreate('registrar.verify_grades', 'web');
        Role::query()->where('name', 'registrar')->where('guard_name', 'web')->first()?->givePermissionTo('registrar.verify_grades');

        foreach (self::PAGES as $page => $like) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', $like))->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
