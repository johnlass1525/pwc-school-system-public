<?php

namespace App\Modules\Accounts\Support;

use App\Models\User;
use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\Payment;
use App\Modules\Accounting\Filament\Pages\PaymentModification;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Filament\Resources\ExcludedSubjects\ExcludedSubjectResource;
use App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\PaymentSchemes\PaymentSchemeResource;
use App\Modules\Accounting\Filament\Resources\Payments\PaymentResource;
use App\Modules\Accounting\Filament\Resources\PromissoryNotes\PromissoryNoteResource;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Departments\DepartmentResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Modules\HR\Filament\Resources\Positions\PositionResource;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\DropSubjects;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Pages\Grades\ConvertIncToFailed;
use App\Modules\Registrar\Filament\Pages\Grades\GradeCertification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeModification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeReleasing;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsFinalReport;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsVerification;
use App\Modules\Registrar\Filament\Pages\Grades\GradingSystem;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use App\Modules\Registrar\Filament\Resources\Programs\ProgramResource;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Students\Filament\Pages\ChangeCriticalInfo;
use App\Modules\Students\Filament\Resources\Students\StudentResource;

/**
 * Page-by-page access. Every panel page needs its "page.<key>" permission (roles get the pages
 * of their modules from RolesAndPermissionsSeeder). Giving a page to one user directly also gives
 * the action permissions that page needs ("grants"), so the page is fully usable.
 */
final class PageAccess
{
    /**
     * key => [label, group, page class, permissions the page needs to be fully usable]
     *
     * @var array<string, array{0: string, 1: string, 2: class-string, 3: array<int, string>}>
     */
    public const PAGES = [
        'students.students' => ['Registration & student records', 'Admission', StudentResource::class, ['students.view', 'students.create', 'students.update', 'students.delete']],
        'students.critical_info' => ['Change critical info.', 'Admission', ChangeCriticalInfo::class, ['students.view', 'students.critical']],

        'registrar.enrollments' => ['Enrollments', 'Registrar', EnrollmentResource::class, ['registrar.view', 'registrar.enroll', 'students.view']],
        'registrar.add_subjects' => ['Add subjects (also from other course)', 'Registrar', AddSubjects::class, ['registrar.view', 'registrar.enroll']],
        'registrar.override_load' => ['Override student load', 'Registrar', OverrideStudentLoad::class, ['registrar.view', 'registrar.enroll']],
        'registrar.drop_subjects' => ['Drop / withdraw subjects', 'Registrar', DropSubjects::class, ['registrar.view', 'registrar.enroll']],
        'registrar.sections' => ['Sections & class lists', 'Registrar', SectionResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.class_programs' => ['Class programs', 'Registrar', ClassPrograms::class, ['registrar.view', 'registrar.setup']],
        'registrar.faculty_subjects' => ['Subjects faculty can teach', 'Registrar', FacultySubjects::class, ['registrar.view', 'registrar.setup']],
        'registrar.grading_system' => ['Grading System', 'Registrar - Grades', GradingSystem::class, ['registrar.view', 'registrar.setup']],
        'registrar.encode_grades' => ['Grade Sheets', 'Registrar - Grades', EncodeGrades::class, ['registrar.view', 'registrar.grades']],
        'registrar.grade_sheets_final_report' => ['Grade Sheets Final Report', 'Registrar - Grades', GradeSheetsFinalReport::class, ['registrar.view', 'registrar.grades']],
        'registrar.grade_releasing' => ['Grade Releasing', 'Registrar - Grades', GradeReleasing::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.grade_certification' => ['Grade Certification', 'Registrar - Grades', GradeCertification::class, ['registrar.view', 'registrar.documents']],
        'registrar.grade_sheets_verification' => ['Grade Sheets Verification', 'Registrar - Grades', GradeSheetsVerification::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.grade_modification' => ['Grade Modification', 'Registrar - Grades', GradeModification::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.convert_inc' => ['Convert INC to Failed Grade', 'Registrar - Grades', ConvertIncToFailed::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.issued_documents' => ['Issued documents', 'Registrar', DocumentIssuanceResource::class, ['registrar.view', 'registrar.documents']],

        'registrar.school_years' => ['School years', 'Registrar setup', SchoolYearResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.grade_levels' => ['Grade levels & subjects', 'Registrar setup', GradeLevelResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.programs' => ['Programs & strands', 'Registrar setup', ProgramResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.curricula' => ['Curricula', 'Registrar setup', CurriculumResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.subjects' => ['Subjects', 'Registrar setup', SubjectResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.rooms' => ['Rooms', 'Registrar setup', RoomResource::class, ['registrar.view', 'registrar.setup']],

        'hr.employees' => ['Employees (incl. pay and IDs)', 'HR', EmployeeResource::class, ['hr.view', 'hr.manage']],
        'hr.leave_requests' => ['Leave requests: file own leave', 'HR', LeaveRequestResource::class, ['hr.file_own_leave']],
        'hr.leave_approval' => ['Leave requests: approve others', 'HR', LeaveRequestResource::class, ['hr.view', 'hr.approve_leave']],
        'hr.attendance' => ['Attendance', 'HR', AttendanceLogResource::class, ['hr.view', 'hr.attendance']],
        'hr.departments' => ['Departments', 'HR setup', DepartmentResource::class, ['hr.view', 'hr.manage']],
        'hr.positions' => ['Positions', 'HR setup', PositionResource::class, ['hr.view', 'hr.manage']],
        'hr.leave_types' => ['Leave types', 'HR setup', LeaveTypeResource::class, ['hr.view', 'hr.manage']],

        'fees.assessment' => ['Assessment', 'Fees & Assessment', Assessment::class, ['fees.view', 'fees.assess']],
        'fees.payment' => ['Payment (cashier)', 'Fees & Assessment', Payment::class, ['fees.view', 'fees.collect']],
        'fees.promissory_notes' => ['Promissory notes', 'Fees & Assessment', PromissoryNoteResource::class, ['fees.view', 'fees.promissory']],
        'fees.receipts' => ['Official receipts (re-print, cancel)', 'Fees & Assessment', PaymentResource::class, ['fees.view', 'fees.collect', 'fees.cancel']],
        'fees.adjustments' => ['Fee adjustments', 'Fees & Assessment', FeeAdjustmentResource::class, ['fees.view', 'fees.adjust']],
        'fees.ledger' => ['Student ledger', 'Fees & Assessment', StudentLedger::class, ['fees.view']],
        'fees.collection' => ['Daily cash collection', 'Fees & Assessment', DailyCashCollection::class, ['fees.view']],
        'fees.fees' => ['Fees (tuition, misc., other charges)', 'Fee maintenance', FeeResource::class, ['fees.view', 'fees.setup']],
        'fees.excluded_subjects' => ['Excluded subjects', 'Fee maintenance', ExcludedSubjectResource::class, ['fees.view', 'fees.setup']],
        'fees.payment_schemes' => ['Payment schemes', 'Fee maintenance', PaymentSchemeResource::class, ['fees.view', 'fees.setup']],
        'fees.educational_assistance' => ['Fee adjustment types', 'Fee maintenance', \App\Modules\Accounting\Filament\Resources\EducationalAssistances\EducationalAssistanceResource::class, ['fees.view', 'fees.setup']],
        'fees.payment_modification' => ['Payment modification', 'Fee maintenance', PaymentModification::class, ['fees.view', 'fees.modify']],

        'accounts.users' => ['User accounts', 'Settings', UserResource::class, ['accounts.manage']],
    ];

    public static function permission(string $key): string
    {
        return "page.{$key}";
    }

    /** @return array<int, string> page keys that open the given page class */
    public static function keysFor(string $class): array
    {
        return array_keys(array_filter(self::PAGES, fn (array $page) => $page[2] === $class));
    }

    /** Whether the signed-in user (or $user) may open the page class. Pages not listed are open to all. */
    public static function allows(string $class, ?User $user = null): bool
    {
        $user ??= auth()->user();
        $keys = self::keysFor($class);

        if ($keys === []) {
            return true;
        }
        if (! $user instanceof User) {
            return false;
        }

        foreach ($keys as $key) {
            if ($user->can(self::permission($key))) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> page keys matching "registrar.*" style patterns */
    public static function expand(array $patterns): array
    {
        return collect(array_keys(self::PAGES))
            ->filter(fn (string $key) => collect($patterns)->contains(fn (string $p) => str_ends_with($p, '.*') ? str_starts_with($key, substr($p, 0, -1)) : $p === $key))
            ->values()
            ->all();
    }

    /** @return array<string, array<string, string>> group => [key => label] for the account form */
    public static function grouped(): array
    {
        return collect(self::PAGES)
            ->groupBy(fn (array $page) => $page[1], preserveKeys: true)
            ->map(fn ($pages) => $pages->map(fn (array $page) => $page[0])->all())
            ->all();
    }
}
