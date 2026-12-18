<?php

namespace App\Modules\Accounts\Support;

use App\Models\User;
use App\Modules\Accounting\Filament\Pages\Assessment;
use App\Modules\Accounting\Filament\Pages\Books;
use App\Modules\Accounting\Filament\Pages\Collections;
use App\Modules\Accounting\Filament\Pages\DailyCashCollection;
use App\Modules\Accounting\Filament\Pages\InstallmentFees;
use App\Modules\Accounting\Filament\Pages\OtherSchoolFees;
use App\Modules\Accounting\Filament\Pages\Payment;
use App\Modules\Accounting\Filament\Pages\PaymentModification;
use App\Modules\Accounting\Filament\Pages\Receivables;
use App\Modules\Accounting\Filament\Pages\StudentLedger;
use App\Modules\Accounting\Filament\Resources\ChartAccounts\ChartAccountResource;
use App\Modules\Accounting\Filament\Resources\EducationalAssistances\EducationalAssistanceResource;
use App\Modules\Accounting\Filament\Resources\ExcludedSubjects\ExcludedSubjectResource;
use App\Modules\Accounting\Filament\Resources\FeeAdjustments\FeeAdjustmentResource;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Modules\Accounting\Filament\Resources\Payments\PaymentResource;
use App\Modules\Accounting\Filament\Resources\PaymentSchemes\PaymentSchemeResource;
use App\Modules\Accounting\Filament\Resources\PromissoryNotes\PromissoryNoteResource;
use App\Modules\Accounts\Enums\ApplicationFixScreen;
use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Filament\Pages\AccountAccessChanges;
use App\Modules\Accounts\Filament\Pages\ApplicationFix;
use App\Modules\Accounts\Filament\Pages\FinalGradeModification;
use App\Modules\Accounts\Filament\Pages\ParentAccounts;
use App\Modules\Accounts\Filament\Pages\SetParameters;
use App\Modules\Accounts\Filament\Pages\StudentPassword;
use App\Modules\Accounts\Filament\Pages\SystemColorScheme;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Filament\SystemAdministrationMenu;
use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Pages\BiometricPunchHistory;
use App\Modules\HR\Filament\Pages\Edtr;
use App\Modules\HR\Filament\Pages\EdtrReports;
use App\Modules\HR\Filament\Pages\EdtrZonePunchHistory;
use App\Modules\HR\Filament\Pages\EdtrZoning;
use App\Modules\HR\Filament\Pages\HrReports;
use App\Modules\HR\Filament\Pages\LeaveWorkflows;
use App\Modules\HR\Filament\Pages\OfficialBusiness;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\HR\Filament\Pages\PersonnelBatchPrint;
use App\Modules\HR\Filament\Pages\PersonnelMaintenance;
use App\Modules\HR\Filament\Pages\PreviousEmploymentRecord;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreatePersonnelProfile;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\FacultyQuestionnaireResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\Pages\ManualLeaveUpdate;
use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Filament\Pages\AssetInventory;
use App\Modules\Payroll\Filament\Pages\LoanBalances;
use App\Modules\Payroll\Filament\Pages\MyPayslips;
use App\Modules\Payroll\Filament\Pages\MySupplyRequests;
use App\Modules\Payroll\Filament\Pages\PayHistory;
use App\Modules\Payroll\Filament\Pages\PayrollRunReports;
use App\Modules\Payroll\Filament\Pages\PayrollSetup;
use App\Modules\Payroll\Filament\Pages\RemittanceReports;
use App\Modules\Payroll\Filament\Pages\SupplyReports;
use App\Modules\Payroll\Filament\Pages\ThirteenthMonthReport;
use App\Modules\Payroll\Filament\Pages\Warehousing;
use App\Modules\Payroll\Filament\Resources\Overtimes\OvertimeResource;
use App\Modules\Payroll\Filament\Resources\PayItems\PayItemResource;
use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Procurement\Filament\Pages\Canvassing;
use App\Modules\Procurement\Filament\Pages\Procurement;
use App\Modules\Procurement\Filament\Pages\PurchaseApprovals;
use App\Modules\Registrar\Filament\Pages\AddSubjects;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirements;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirementsReport;
use App\Modules\Registrar\Filament\Pages\Admission\CopyRequirements;
use App\Modules\Registrar\Filament\Pages\Admission\StudentAdmission;
use App\Modules\Registrar\Filament\Pages\Advising\SearchSubject;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\ChangeSchedule;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\MoveStudents;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\PrintStudentLoad;
use App\Modules\Registrar\Filament\Pages\ChangeOfSubjects\ReassignUnits;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\ClassesWithoutRoom;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\ClassProgramPerSubject;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\PrintClassProgram;
use App\Modules\Registrar\Filament\Pages\ClassPrograms\SubjectOfferingPerDepartment;
use App\Modules\Registrar\Filament\Pages\CopyClassPrograms;
use App\Modules\Registrar\Filament\Pages\CrossEnroleeGradeEncoding;
use App\Modules\Registrar\Filament\Pages\Curriculum\CopyDeleteCurriculum;
use App\Modules\Registrar\Filament\Pages\Curriculum\CourseOfferingSubjects;
use App\Modules\Registrar\Filament\Pages\Curriculum\SubjectsWithoutCreditUnit;
use App\Modules\Registrar\Filament\Pages\DropSubjects;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Filament\Pages\Faculty\FacultyLoadSummary;
use App\Modules\Registrar\Filament\Pages\Faculty\FacultyReports;
use App\Modules\Registrar\Filament\Pages\Faculty\LoadingScheduling;
use App\Modules\Registrar\Filament\Pages\Faculty\PlottedLoad;
use App\Modules\Registrar\Filament\Pages\Faculty\Substitution;
use App\Modules\Registrar\Filament\Pages\Faculty\TeachingLoadAssignment;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Filament\Pages\Grades\ConvertIncToFailed;
use App\Modules\Registrar\Filament\Pages\Grades\GradeCertification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeModification;
use App\Modules\Registrar\Filament\Pages\Grades\GradeReleasing;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsFinalReport;
use App\Modules\Registrar\Filament\Pages\Grades\GradeSheetsVerification;
use App\Modules\Registrar\Filament\Pages\Grades\GradingSystem;
use App\Modules\Registrar\Filament\Pages\Graduates\CandidatesForGraduation;
use App\Modules\Registrar\Filament\Pages\Graduates\GraduatesManagement;
use App\Modules\Registrar\Filament\Pages\Graduates\SearchGraduateRecords;
use App\Modules\Registrar\Filament\Pages\MinimumSubjectCapacity;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentDataManagement;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentGradeEncoding;
use App\Modules\Registrar\Filament\Pages\OverrideStudentLoad;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesRecords;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ChedEnrolmentBilling;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ConfirmEnrollment;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\GradeEncodingStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MessageSystem;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MultipleRemarksEncoding;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\OfficialTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\PromotionalReport;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ResidencyStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SchoolsAccredited;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SecondCourseInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsPerGradeStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TesdaReports;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TopStudents;
use App\Modules\Registrar\Filament\Pages\Reports\ClassLists;
use App\Modules\Registrar\Filament\Pages\Reports\DroppedSubjects;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentActivity;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentLists;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentSummary;
use App\Modules\Registrar\Filament\Pages\Reports\PreviousSchoolSummary;
use App\Modules\Registrar\Filament\Pages\Reports\SearchStudent;
use App\Modules\Registrar\Filament\Pages\Reports\StudentMasterList;
use App\Modules\Registrar\Filament\Pages\Reports\StudentSchedules;
use App\Modules\Registrar\Filament\Pages\Reports\StudentsNotEnrolled;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomAssignments;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomListings;
use App\Modules\Registrar\Filament\Pages\RoomsMonitoring\RoomSchedule;
use App\Modules\Registrar\Filament\Pages\Statistics\Enrollees;
use App\Modules\Registrar\Filament\Pages\Statistics\EnrollmentComparison;
use App\Modules\Registrar\Filament\Pages\Statistics\RoomStatistics;
use App\Modules\Registrar\Filament\Pages\Statistics\SubjectsSchedule;
use App\Modules\Registrar\Filament\Pages\Statistics\SubjectStatistics;
use App\Modules\Registrar\Filament\Pages\StudentCourseEvaluation;
use App\Modules\Registrar\Filament\Pages\StudentOverloadDetail;
use App\Modules\Registrar\Filament\Pages\StudentRepeater;
use App\Modules\Registrar\Filament\Pages\SubjectUnitsCreditation;
use App\Modules\Registrar\Filament\Pages\TransfereeInfoMaintenance;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\GradeLevels\GradeLevelResource;
use App\Modules\Registrar\Filament\Resources\Programs\ProgramResource;
use App\Modules\Registrar\Filament\Resources\RoomReservations\RoomReservationResource;
use App\Modules\Registrar\Filament\Resources\Rooms\RoomResource;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Students\Filament\Pages\Admission;
use App\Modules\Students\Filament\Pages\ChangeCriticalInfo;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Facades\Filament;

/**
 * Page-by-page access. Every panel page needs its "page.<key>" permission (roles get the pages
 * of their modules from RolesAndPermissionsSeeder). Giving a page to one user directly also gives
 * the action permissions that page needs ("grants"), so the page is fully usable. A page a user's
 * role opens can be left out for that user (users.excluded_pages).
 */
final class PageAccess
{
    /**
     * key => [label, group, page class, permissions the page needs to be fully usable]
     *
     * @var array<string, array{0: string, 1: string, 2: class-string, 3: array<int, string>}>
     */
    public const PAGES = [
        'students.students' => ['Registration / View-Edit Information (student records)', 'Admission', StudentResource::class, ['students.view', 'students.create', 'students.update', 'students.delete']],
        'students.critical_info' => ["Change Student's Critical Information", 'Admission', ChangeCriticalInfo::class, ['students.view', 'students.critical']],
        'students.courses_offered' => ['Courses Offered', 'Admission', Admission\CoursesOffered::class, ['students.view']],
        'students.courses_curriculum' => ['Courses Curriculum', 'Admission', Admission\CoursesCurriculum::class, ['students.view']],
        'students.courses_fees' => ['Courses Fees', 'Admission', Admission\CoursesFees::class, ['students.view']],
        'students.accredited_schools' => ['Accredited Schools List', 'Admission', Admission\AccreditedSchoolsList::class, ['students.view']],
        'students.picture' => ['Upload/Delete Picture', 'Admission', Admission\UploadPicture::class, ['students.view', 'students.update']],
        'students.old_student' => ['Create Old Student Basic Information', 'Admission', Admission\CreateOldStudent::class, ['students.view', 'students.create']],
        'students.recruitment_info' => ['Recruitment Info', 'Admission', Admission\RecruitmentInfo::class, ['students.view', 'students.update']],
        'students.search' => ['Search: Students', 'Admission', Admission\SearchStudents::class, ['students.view']],
        'students.temporary' => ['Search: Temporary Students', 'Admission', Admission\TemporaryStudents::class, ['students.view']],
        'students.old_progress' => ['Search: OLD Stud Enrollment Progress', 'Admission', Admission\OldStudentEnrollmentProgress::class, ['students.view']],
        'students.recruitment_listing' => ['Search: Recruitment Listing', 'Admission', Admission\RecruitmentListing::class, ['students.view']],

        'fees.collection_summary' => ['Collections: Collection Summary', 'Fees & Assessment', Collections\CollectionSummary::class, ['fees.view']],
        'fees.collections_by_fee_type' => ['Collections: Collections by Fee Type', 'Fees & Assessment', Collections\CollectionsByFeeType::class, ['fees.view']],
        'fees.or_register' => ['Collections: OR Register', 'Fees & Assessment', Collections\OrRegister::class, ['fees.view']],
        'fees.discounts_report' => ['Collections: Discounts & Scholarships', 'Fees & Assessment', Collections\DiscountsAndScholarships::class, ['fees.view']],
        'fees.receivables_summary' => ['Receivables: Receivables Summary', 'Fees & Assessment', Receivables\ReceivablesSummary::class, ['fees.view']],
        'fees.students_with_balances' => ['Receivables: Students with Balances', 'Fees & Assessment', Receivables\StudentsWithBalances::class, ['fees.view']],
        'fees.statements' => ['Receivables: Statements of Account', 'Fees & Assessment', Receivables\StatementsOfAccount::class, ['fees.view']],
        'fees.promissory_monitoring' => ['Receivables: Promissory Note Monitoring', 'Fees & Assessment', Receivables\PromissoryNoteMonitoring::class, ['fees.view']],
        'fees.old_balances' => ['Receivables: Old Balances', 'Fees & Assessment', Receivables\OldBalances::class, ['fees.view']],

        'books.chart' => ['Chart of Accounts', 'Accounting', ChartAccountResource::class, ['books.view', 'books.manage']],
        'books.journal' => ['General Journal', 'Accounting', JournalEntryResource::class, ['books.view', 'books.manage']],
        'books.ledger' => ['General Ledger', 'Accounting', Books\GeneralLedger::class, ['books.view']],
        'books.trial_balance' => ['Trial Balance', 'Accounting', Books\TrialBalance::class, ['books.view']],
        'books.income_statement' => ['Income Statement', 'Accounting', Books\IncomeStatement::class, ['books.view']],
        'books.balance_sheet' => ['Balance Sheet', 'Accounting', Books\BalanceSheet::class, ['books.view']],

        'registrar.enrollments' => ['Enrollments / Advise a student', 'Enrollment - Advising & Scheduling', EnrollmentResource::class, ['registrar.view', 'registrar.enroll', 'students.view']],
        'registrar.add_subjects' => ['Add / Add Subject (Other Course) / Allow Pre-requisite Subject', 'Enrollment - Change of Subjects', AddSubjects::class, ['registrar.view', 'registrar.enroll']],
        'registrar.override_load' => ['Student Load (override student load)', 'Registrar', OverrideStudentLoad::class, ['registrar.view', 'registrar.enroll']],
        'registrar.drop_subjects' => ['Drop/Withdraw subjects', 'Enrollment - Change of Subjects', DropSubjects::class, ['registrar.view', 'registrar.enroll']],
        'registrar.sections' => ['Sections & class lists', 'Enrollment', SectionResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.class_programs' => ['New Class Program/Sections (class programs)', 'Enrollment - Class Programs', ClassPrograms::class, ['registrar.view', 'registrar.setup']],
        'registrar.faculty_subjects' => ['Subjects To Handle (subjects faculty can teach)', 'Enrollment - Faculty', FacultySubjects::class, ['registrar.view', 'registrar.setup']],
        'registrar.grading_system' => ['Grade Sheet Setting (grading system)', 'Registrar - Grades', GradingSystem::class, ['registrar.view', 'registrar.setup']],
        'registrar.encode_grades' => ['Grade Sheets', 'Registrar - Grades', EncodeGrades::class, ['registrar.view', 'registrar.grades']],
        'registrar.grade_sheets_final_report' => ['Grade Sheets Final Report', 'Registrar - Grades', GradeSheetsFinalReport::class, ['registrar.view', 'registrar.grades']],
        'registrar.grade_releasing' => ['Grade Releasing', 'Registrar - Grades', GradeReleasing::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.grade_certification' => ['Grade Certification', 'Registrar - Grades', GradeCertification::class, ['registrar.view', 'registrar.documents']],
        'registrar.grade_sheets_verification' => ['Grade Sheets Verification', 'Registrar - Grades', GradeSheetsVerification::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.grade_modification' => ['Grade Modification', 'Registrar - Grades', GradeModification::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.convert_inc' => ['Convert INC to Failed Grade', 'Registrar - Grades', ConvertIncToFailed::class, ['registrar.view', 'registrar.verify_grades']],
        'registrar.issued_documents' => ['Issued documents', 'Registrar', DocumentIssuanceResource::class, ['registrar.view', 'registrar.documents']],
        'registrar.student_course_evaluation' => ['Student Course Evaluation', 'Registrar', StudentCourseEvaluation::class, ['registrar.view']],
        'registrar.entrance_data' => ['Entrance Data', 'Registrar', EntranceDataPage::class, ['registrar.view']],
        'registrar.cross_enrolee_grades' => ['Cross-Enrolee Grade Encoding', 'Registrar', CrossEnroleeGradeEncoding::class, ['registrar.view', 'registrar.documents']],
        'registrar.admission_requirements' => ['Admission Requirements', 'Registrar', AdmissionRequirements::class, ['registrar.view']],
        'registrar.transferee_info' => ['Transferee Info Maintenance', 'Registrar', TransfereeInfoMaintenance::class, ['registrar.view']],
        'registrar.subject_units_creditation' => ['Subject Units Creditation', 'Registrar', SubjectUnitsCreditation::class, ['registrar.view']],
        'registrar.second_course_info' => ['Second Course Info Mgmt', 'Registrar', SecondCourseInfo::class, ['registrar.view']],
        'registrar.residency_status' => ['Residency Status', 'Registrar', ResidencyStatus::class, ['registrar.view']],
        'registrar.top_students' => ['Top Students', 'Registrar', TopStudents::class, ['registrar.view']],
        'registrar.schools_accredited' => ['Schools Accredited', 'Registrar', SchoolsAccredited::class, ['registrar.view']],
        'registrar.multiple_remarks' => ['Multiple Remarks Encoding', 'Registrar', MultipleRemarksEncoding::class, ['registrar.view']],
        'registrar.id_validation' => ['Confirm Enrollment and Print Reg Form', 'Registrar', ConfirmEnrollment::class, ['registrar.view']],
        'registrar.message_system' => ['Message System', 'Registrar', MessageSystem::class, ['registrar.view']],
        'registrar.ched_enrolment_billing' => ['Certificate of Enrolment and Billing (CHED)', 'Registrar', ChedEnrolmentBilling::class, ['registrar.view']],
        'registrar.tesda_reports' => ['TESDA Reports', 'Registrar', TesdaReports::class, ['registrar.view']],
        'registrar.promotional_report' => ['Promotional Report', 'Registrar', PromotionalReport::class, ['registrar.view']],
        'registrar.candidates_records' => ['Records of Candidate for Graduation', 'Registrar', CandidatesRecords::class, ['registrar.view']],
        'registrar.candidates_tor' => ['Official Transcript of Records of Candidate for Graduation', 'Registrar', CandidatesTranscripts::class, ['registrar.view']],
        'registrar.official_tor' => ['Official Transcript of Records', 'Registrar', OfficialTranscripts::class, ['registrar.view']],
        'registrar.students_per_grade_status' => ['List of Students Per Grades Status', 'Registrar', StudentsPerGradeStatus::class, ['registrar.view']],
        'registrar.grade_encoding_status' => ['Grade Encoding Status', 'Registrar', GradeEncodingStatus::class, ['registrar.view']],
        'registrar.students_info' => ['Students Info from GSPIS', 'Registrar', StudentsInfo::class, ['registrar.view']],
        'registrar.student_admission' => ['Student Admission', 'Registrar', StudentAdmission::class, ['registrar.view']],
        'registrar.copy_requirements' => ['Copy Requirements', 'Registrar', CopyRequirements::class, ['registrar.view']],
        'registrar.admission_requirements_report' => ['Admission Requirements Report', 'Registrar', AdmissionRequirementsReport::class, ['registrar.view']],
        'registrar.old_student_data' => ['Old Student Data Mgmt', 'Registrar', OldStudentDataManagement::class, ['registrar.view', 'registrar.documents']],
        'registrar.old_student_grade_encoding' => ['Old Student Data Mgmt - Grade Encoding', 'Registrar', OldStudentGradeEncoding::class, ['registrar.view', 'registrar.documents']],
        'registrar.graduates_management' => ['Graduates Management', 'Registrar - Graduates', GraduatesManagement::class, ['registrar.view', 'registrar.documents']],
        'registrar.graduation_candidates' => ['Candidates for Graduation', 'Registrar - Graduates', CandidatesForGraduation::class, ['registrar.view', 'registrar.documents']],
        'registrar.graduate_records' => ['Search Records', 'Registrar - Graduates', SearchGraduateRecords::class, ['registrar.view']],

        'registrar.school_years' => ['Set System Dates (school years)', 'Registrar - Registrar setup', SchoolYearResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.grade_levels' => ['Grade/Year levels', 'Registrar - Curriculum', GradeLevelResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.programs' => ['Courses & Strands', 'Registrar - Curriculum', ProgramResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.curricula' => ['Courses Curriculum', 'Registrar - Curriculum', CurriculumResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.subjects_without_credit_unit' => ['Subjects Without Credit Unit', 'Registrar - Curriculum', SubjectsWithoutCreditUnit::class, ['registrar.view']],
        'registrar.copy_delete_curriculum' => ['Copy/Delete Curriculum', 'Registrar - Curriculum', CopyDeleteCurriculum::class, ['registrar.view', 'registrar.setup']],
        'registrar.course_offering_subject' => ['List of Course Offering Subject', 'Registrar - Curriculum', CourseOfferingSubjects::class, ['registrar.view']],
        'registrar.subjects' => ['Subject Maintenance', 'Registrar - Curriculum', SubjectResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.rooms' => ['Maintenance / Room Capacity', 'Enrollment - Rooms Monitoring', RoomResource::class, ['registrar.view', 'registrar.setup']],
        'registrar.room_assignments' => ['Assignments', 'Enrollment - Rooms Monitoring', RoomAssignments::class, ['registrar.view', 'registrar.setup']],
        'registrar.room_schedule' => ['View Room Schedule', 'Enrollment - Rooms Monitoring', RoomSchedule::class, ['registrar.view']],
        'registrar.room_listings' => ['Room Listings', 'Enrollment - Rooms Monitoring', RoomListings::class, ['registrar.view']],
        'registrar.room_reservations' => ['Reserve Room (for Activity)', 'Enrollment - Rooms Monitoring', RoomReservationResource::class, ['registrar.view']],

        'registrar.search_subject' => ['Search Subject', 'Enrollment - Advising & Scheduling', SearchSubject::class, ['registrar.view']],
        // The Assessment page linked after Advise a student (the same page as fees.assessment; user request 2026-12-18).
        Assessment::ADVISING_PAGE => ['Assessment', 'Enrollment - Advising & Scheduling', Assessment::class, ['fees.view', 'fees.assess']],

        'registrar.change_schedule' => ['Change Schedule', 'Enrollment - Change of Subjects', ChangeSchedule::class, ['registrar.view', 'registrar.enroll']],
        'registrar.move_students' => ['Move Students', 'Enrollment - Change of Subjects', MoveStudents::class, ['registrar.view', 'registrar.enroll']],
        'registrar.reassign_units' => ['Re-assign units (Lec/Lab)', 'Enrollment - Change of Subjects', ReassignUnits::class, ['registrar.view', 'registrar.enroll']],
        'registrar.print_load' => ['Print New Student Load', 'Enrollment - Change of Subjects', PrintStudentLoad::class, ['registrar.view', 'registrar.enroll']],

        'registrar.copy_class_program' => ['Use Previous Class Program', 'Enrollment - Class Programs', CopyClassPrograms::class, ['registrar.view', 'registrar.setup']],
        'registrar.print_class_program' => ['Print Class Program', 'Enrollment - Class Programs', PrintClassProgram::class, ['registrar.view']],
        'registrar.class_program_per_subject' => ['Class Program Per Subject', 'Enrollment - Class Programs', ClassProgramPerSubject::class, ['registrar.view']],
        'registrar.classes_without_room' => ['Class Program without Room Assignment', 'Enrollment - Class Programs', ClassesWithoutRoom::class, ['registrar.view']],
        'registrar.subject_offering_per_department' => ['Subject Offering Per College/Dept', 'Enrollment - Class Programs', SubjectOfferingPerDepartment::class, ['registrar.view']],

        'registrar.faculty_loading' => ['Loading/Scheduling', 'Enrollment - Faculty', LoadingScheduling::class, ['registrar.view', 'registrar.setup']],
        'registrar.faculty_substitution' => ['Substitution', 'Enrollment - Faculty', Substitution::class, ['registrar.view', 'registrar.setup']],
        'registrar.teaching_load' => ['Teaching Load Assignment', 'Enrollment - Faculty', TeachingLoadAssignment::class, ['registrar.view']],
        'registrar.plotted_load' => ['View/Print Plotted Load', 'Enrollment - Faculty', PlottedLoad::class, ['registrar.view']],
        'registrar.faculty_load_summary' => ['Summary of Faculty Load', 'Enrollment - Faculty', FacultyLoadSummary::class, ['registrar.view']],
        'registrar.faculty_reports' => ['Faculty Reports', 'Enrollment - Faculty', FacultyReports::class, ['registrar.view']],

        'registrar.enrollment_summary' => ['Enrollment Reports (enrollment summary)', 'Enrollment - Reports', EnrollmentSummary::class, ['registrar.view']],
        'registrar.previous_school_summary' => ['Summary of Stud From Prev School', 'Enrollment - Reports', PreviousSchoolSummary::class, ['registrar.view']],
        'registrar.class_lists' => ['Class Lists', 'Enrollment - Reports', ClassLists::class, ['registrar.view']],
        'registrar.dropped_subjects_report' => ['Dropped Subject Student List', 'Enrollment - Reports', DroppedSubjects::class, ['registrar.view']],
        'registrar.enrollment_activity' => ['Enrollment Add/Drop/Advised by Information', 'Enrollment - Reports', EnrollmentActivity::class, ['registrar.view']],
        'registrar.enrollment_lists' => ['Enrollment List', 'Enrollment - Reports', EnrollmentLists::class, ['registrar.view']],
        'registrar.search_student' => ['Search Student', 'Enrollment - Reports', SearchStudent::class, ['registrar.view']],
        'registrar.student_master_list' => ['Student Master List', 'Enrollment - Reports', StudentMasterList::class, ['registrar.view']],
        'registrar.student_schedules' => ["Students' Schedules", 'Enrollment - Reports', StudentSchedules::class, ['registrar.view']],
        'registrar.students_not_enrolled' => ['List of Student not Enrolled', 'Enrollment - Reports', StudentsNotEnrolled::class, ['registrar.view']],

        'registrar.enrollees' => ['Enrollees', 'Enrollment - Statistics', Enrollees::class, ['registrar.view']],
        'registrar.enrollment_comparison' => ['Enrollment Comparison', 'Enrollment - Statistics', EnrollmentComparison::class, ['registrar.view']],
        'registrar.room_statistics' => ['Rooms', 'Enrollment - Statistics', RoomStatistics::class, ['registrar.view']],
        'registrar.subject_statistics' => ['Subjects', 'Enrollment - Statistics', SubjectStatistics::class, ['registrar.view']],
        'registrar.subjects_schedule' => ['Subjects Schedule', 'Enrollment - Statistics', SubjectsSchedule::class, ['registrar.view']],

        'hr.employees' => ['Personal Data / Profile (employee records)', 'HR - Personnel', EmployeeResource::class, ['hr.view', 'hr.manage']],
        'hr.previous_employment' => ['Previous Employment', 'HR - Personnel', PreviousEmploymentRecord::class, ['hr.view', 'hr.manage']],
        'hr.service_record' => ['Service Record', 'HR - Personnel', ServiceRecordAndEducation::class, ['hr.view', 'hr.manage']],
        'hr.education' => ['Education', 'HR - Personnel', ServiceRecordAndEducation::class, ['hr.view', 'hr.manage']],
        'hr.official_business' => ['Official Business', 'HR - Personnel', OfficialBusiness::class, ['hr.view', 'hr.manage']],
        'hr.assign_rfid' => ['Assign RFID Card', 'HR - Personnel', BiometricEnrollmentPage::class, ['hr.view', 'hr.manage']],
        'hr.fingerprint_enrollment' => ['Fingerprint Enrollment', 'HR - Personnel', BiometricEnrollmentPage::class, ['hr.view', 'hr.manage']],

        'hr.leave_requests' => ['Application (file own leave)', 'HR - Leave Application', LeaveRequestResource::class, ['hr.file_own_leave']],
        'hr.leave_approval' => ['Application (approve leave)', 'HR - Leave Application', LeaveRequestResource::class, ['hr.view', 'hr.approve_leave']],
        'hr.leave_types' => ['Leave Setting', 'HR - Leave Application', LeaveTypeResource::class, ['hr.view', 'hr.manage']],
        'hr.leave_summary' => ['Leave Summary', 'HR - Leave Application', LeaveWorkflows::class, ['hr.file_own_leave']],
        'hr.manual_leave_update' => ['Manual Leave Update', 'HR - Leave Application', ManualLeaveUpdate::class, ['hr.view', 'hr.manage']],
        'hr.apply_leave_credit' => ['Apply Leave Credit', 'HR - Leave Application', LeaveWorkflows::class, ['hr.view', 'hr.manage']],
        'hr.start_leave_interval' => ['Start of Leave Interval', 'HR - Leave Application', LeaveWorkflows::class, ['hr.view', 'hr.manage']],

        'hr.attendance' => ['Attendance / Adjust Time-in / Time-out', 'Edtr - DTR Operations', AttendanceLogResource::class, ['hr.view', 'hr.attendance']],
        'hr.biometric_punch_history' => ['Biometric Punch History', 'HR - Attendance', BiometricPunchHistory::class, ['hr.view', 'hr.attendance']],
        'hr.evaluations' => ['Evaluation', 'HR - Evaluation', FacultyEvaluationResource::class, ['hr.evaluate']],
        'hr.questionnaires' => ['Evaluation Questionnaires', 'HR - Evaluation', FacultyQuestionnaireResource::class, ['hr.evaluate']],

        'hr.security-maintenance.personal-data' => ['Personal Data', SecurityMaintenanceResource::GROUP, SecurityMaintenanceResource::class, ['hr.view', 'hr.manage']],
        'hr.security-maintenance.201-file' => ['201 File', SecurityMaintenanceResource::GROUP, SecurityMaintenanceFiles::class, ['hr.view', 'hr.manage']],
        'hr.security-maintenance.dtr' => ['DTR Generator', SecurityMaintenanceResource::GROUP, SecurityMaintenanceDtr::class, ['hr.view', 'hr.attendance']],

        'fees.assessment' => ['Assessment (Optional fees / Print Form, Re-print Student Assessment)', 'Fees & Assessment', Assessment::class, ['fees.view', 'fees.assess']],
        'fees.payment' => ['Assessed Fees (Enrollment) - cashier payment', 'Fees & Assessment', Payment::class, ['fees.view', 'fees.collect']],
        'fees.installment_fees' => ['Installment Fees', 'Fees & Assessment', InstallmentFees::class, ['fees.view', 'fees.collect']],
        'fees.other_school_fees' => ['Other School Fees', 'Fees & Assessment', OtherSchoolFees::class, ['fees.view', 'fees.collect']],
        'fees.promissory_notes' => ['Promissory notes', 'Fees & Assessment', PromissoryNoteResource::class, ['fees.view', 'fees.promissory']],
        'fees.receipts' => ['Re-print OR / Cancel OR / Check Payment Mgmt / Credit Card/E-Pay Mgmt', 'Fees & Assessment', PaymentResource::class, ['fees.view', 'fees.collect', 'fees.cancel']],
        'fees.adjustments' => ['Fee adjustments', 'Fees & Assessment', FeeAdjustmentResource::class, ['fees.view', 'fees.adjust']],
        'fees.ledger' => ['Student ledger', 'Fees & Assessment', StudentLedger::class, ['fees.view']],
        'fees.collection' => ['Daily cash collection', 'Fees & Assessment', DailyCashCollection::class, ['fees.view']],
        'fees.fees' => ['Fees: College / BED / SHS / Tuition list', 'Fees & Assessment - Fee maintenance', FeeResource::class, ['fees.view', 'fees.setup']],
        'fees.excluded_subjects' => ['Excluded subjects', 'Fees & Assessment - Fee maintenance', ExcludedSubjectResource::class, ['fees.view', 'fees.setup']],
        'fees.payment_schemes' => ['Payment schemes', 'Fees & Assessment - Fee maintenance', PaymentSchemeResource::class, ['fees.view', 'fees.setup']],
        'fees.educational_assistance' => ['Fee adjustment types', 'Fees & Assessment - Fee maintenance', EducationalAssistanceResource::class, ['fees.view', 'fees.setup']],
        'fees.payment_modification' => ['Modifications (payment modification)', 'Fees & Assessment - Payment', PaymentModification::class, ['fees.view', 'fees.modify']],

        'payroll.runs' => ['Payroll Runs (register, payslips, post)', 'Payroll', PayrollRunResource::class, ['payroll.view']],
        'payroll.pay_items' => ['Pay Items (allowances, deductions)', 'Payroll', PayItemResource::class, ['payroll.view']],
        'payroll.overtime' => ['Overtime (approved overtime)', 'Payroll', OvertimeResource::class, ['payroll.view']],
        'payroll.run_reports' => ['Payroll Register and Payslips (print a run\'s register, payslips, bank file)', 'Payroll - Reports', PayrollRunReports::class, ['payroll.view']],
        'payroll.remittances' => ['Remittance Reports', 'Payroll - Reports', RemittanceReports::class, ['payroll.view']],
        'payroll.loans' => ['Loan Balances (loans and their history)', 'Payroll - Reports', LoanBalances::class, ['payroll.view']],
        'payroll.pay_history' => ['Pay History (earnings and deductions breakdown)', 'Payroll - Reports', PayHistory::class, ['payroll.view']],
        'payroll.thirteenth_month' => ['13th Month Pay (basic earned, accrued and paid)', 'Payroll - Reports', ThirteenthMonthReport::class, ['payroll.view']],
        'payroll.my_payslips' => ['My Payslips (own payslips)', 'Payroll', MyPayslips::class, ['payroll.own_payslips']],
        'payroll.setup' => ['Payroll Setup (SSS, PhilHealth, Pag-IBIG, tax tables)', 'Payroll', PayrollSetup::class, ['payroll.view']],

        'accounts.users' => ['User accounts', SystemAdministrationMenu::GROUP, UserResource::class, ['accounts.manage']],
        'accounts.student_password' => ['Student Password', SystemAdministrationMenu::GROUP, StudentPassword::class, []],
        'accounts.parent_accounts' => ['Parent Accounts', SystemAdministrationMenu::GROUP, ParentAccounts::class, []],
        'accounts.personnel_profile' => ['Profile', SystemAdministrationMenu::GROUP, CreatePersonnelProfile::class, ['hr.view', 'hr.manage']],
        'hr.fingerprint_bypass' => ['Fingerprint Bypass', SystemAdministrationMenu::GROUP, BiometricEnrollmentPage::class, ['hr.view', 'hr.manage']],
        'accounts.branding' => ['Set System Color Scheme', SystemAdministrationMenu::GROUP, SystemColorScheme::class, ['accounts.branding']],
        'accounts.override.minimum_subject_capacity' => ['Min. Subject Capacity', SystemAdministrationMenu::GROUP.' - Override Parameters', MinimumSubjectCapacity::class, ['registrar.view', 'registrar.setup']],
        'accounts.override.student_overload_detail' => ['Student Overload Detail', SystemAdministrationMenu::GROUP.' - Override Parameters', StudentOverloadDetail::class, ['registrar.view']],
        'accounts.override.student_repeater' => ['Student Repeater', SystemAdministrationMenu::GROUP.' - Override Parameters', StudentRepeater::class, ['registrar.view', 'registrar.enroll']],
        'accounts.system_tracking.final_grade_modification' => ['Final Grade Modification', SystemAdministrationMenu::GROUP.' - System Tracking', FinalGradeModification::class, []],
        'accounts.system_tracking.account_access_changes' => ['Account Access Changes', SystemAdministrationMenu::GROUP.' - System Tracking', AccountAccessChanges::class, []],
    ];

    /** @return array<string, array{string, string, class-string, list<string>}> */
    public static function pages(): array
    {
        $pages = self::PAGES;

        foreach (ParameterScreen::cases() as $screen) {
            $pages[$screen->permissionKey()] = [$screen->label(), SystemAdministrationMenu::GROUP.' - Set Parameters', SetParameters::class, ['accounts.parameters']];
        }

        foreach (ApplicationFixScreen::cases() as $screen) {
            $pages[$screen->permissionKey()] = [$screen->label(), SystemAdministrationMenu::GROUP.' - Application Fix', ApplicationFix::class, ['registrar.view']];
        }

        foreach (Personnel::SCREEN_PAGES as $screen) {
            $pages[Personnel::permissionKey($screen)] = [Personnel::screenLabel($screen), 'HR - Personnel', Personnel::class, ['hr.view', 'hr.manage']];
        }

        foreach (PersonnelScreen::cases() as $screen) {
            $class = $screen === PersonnelScreen::BatchPrint ? PersonnelBatchPrint::class : PersonnelMaintenance::class;
            $pages[$screen->permissionKey()] = [$screen->label(), 'HR - Personnel', $class, ['hr.view', 'hr.manage']];
        }

        foreach (HrReport::cases() as $report) {
            if ($report->isAvailable()) {
                $pages['hr.reports.'.$report->value] = [$report->label(), 'HR - Reports and Statistics', HrReports::class, ['hr.view', 'hr.manage']];
            }
        }

        foreach (Edtr::SCREENS as $group => $screens) {
            foreach ($screens as $screen => $label) {
                if ($screen !== 'adjust-punches') {
                    $pages['hr.edtr.'.$screen] = [$label, 'Edtr - '.$group, Edtr::class, ['hr.view', 'hr.attendance', 'hr.manage']];
                }
            }
        }

        foreach (EdtrReport::cases() as $report) {
            if (! $report->dtrFormat()) {
                $pages[$report->permissionKey()] = [$report->label(), 'Edtr - '.EdtrReports::GROUP, EdtrReports::class, $report->abilities()];
            }
        }

        foreach (EdtrZoning::SCREENS as $screen => $label) {
            $class = $screen === 'zone-punch-history' ? EdtrZonePunchHistory::class : EdtrZoning::class;
            $pages[EdtrZoning::permissionKey($screen)] = [$label, 'Edtr - '.EdtrZoning::GROUP, $class, EdtrZoning::ABILITIES];
        }

        foreach (AssetInventory::SCREENS as $screen => $label) {
            $pages[AssetInventory::permissionKey($screen)] = [$label, AssetInventory::GROUP, AssetInventory::class, ['payroll.view']];
        }

        foreach (Warehousing::SCREENS as $screen => $label) {
            $abilities = $screen === 'department-requests' ? ['warehouse.view', 'warehouse.request'] : ['warehouse.view'];
            $pages[Warehousing::permissionKey($screen)] = [$label, AssetInventory::GROUP.' - Warehousing', Warehousing::class, $abilities];
        }

        foreach (SupplyReport::cases() as $report) {
            if ($report->isSummary()) {
                continue;
            }

            $module = $report->section() === SupplyReport::PROCUREMENT ? Procurement::GROUP : AssetInventory::GROUP;
            $pages[$report->permissionKey()] = [$report->label(), $module.' - '.$report->section(), SupplyReports::class, [$report->ability()]];
        }

        $pages[MySupplyRequests::PERMISSION] = ['My Supply Requests', AssetInventory::GROUP.' - Warehousing', MySupplyRequests::class, ['warehouse.self_request']];
        $pages[Canvassing::PERMISSION] = ['Canvassing', Procurement::GROUP, Canvassing::class, ['procurement.view']];
        $pages[PurchaseApprovals::PERMISSION] = ['Purchase Approvals (also needs an approval permission)', Procurement::GROUP, PurchaseApprovals::class, []];
        foreach (Procurement::SCREENS as $screen => $label) {
            $pages[Procurement::permissionKey($screen)] = [$label, Procurement::GROUP, Procurement::class, ['procurement.view']];
        }

        return $pages;
    }

    public static function permission(string $key): string
    {
        return "page.{$key}";
    }

    /** @return array<int, string> page keys that open the given page class */
    public static function keysFor(string $class): array
    {
        return array_keys(array_filter(self::pages(), fn (array $page) => $page[2] === $class));
    }

    /** The user's permission for the page, unless the page was unticked for them (User accounts; not for super admins). */
    public static function allowsPage(string $key, ?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user instanceof User || ! $user->can(self::permission($key))) {
            return false;
        }

        return ! in_array($key, $user->excluded_pages ?? [], true) || $user->hasRole('super_admin');
    }

    /** Whether the signed-in user (or $user) may open a registered page of the given class. */
    public static function allows(string $class, ?User $user = null): bool
    {
        $user ??= auth()->user();
        $keys = self::keysFor($class);

        if (! $user instanceof User) {
            return false;
        }

        foreach ($keys as $key) {
            if (self::allowsPage($key, $user)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> page keys matching "registrar.*" style patterns */
    public static function expand(array $patterns): array
    {
        return collect(array_keys(self::pages()))
            ->filter(fn (string $key) => collect($patterns)->contains(fn (string $p) => str_ends_with($p, '.*') ? str_starts_with($key, substr($p, 0, -1)) : $p === $key))
            ->values()
            ->all();
    }

    /**
     * Page keys without those in the given modules: a module matches its menu group and its sub-groups
     * ("Enrollment" matches "Enrollment - Faculty", "Registrar" matches "Registrar - Grades").
     *
     * @param  array<int, string>  $keys
     * @param  array<int, string>  $modules
     * @return array<int, string>
     */
    public static function withoutModules(array $keys, array $modules): array
    {
        $pages = self::pages();

        return array_values(array_filter($keys, fn (string $key) => ! collect($modules)
            ->contains(fn (string $module) => str_starts_with($pages[$key][1] ?? '', $module))));
    }

    /** @return array<string, array<string, string>> group => [key => label] for the account form */
    public static function grouped(): array
    {
        // Pages in sidebar order (PageOrder); one not listed follows the page defined before it.
        $position = array_flip(PageOrder::KEYS);
        $rank = [];
        $previous = -1;
        foreach (array_keys(self::pages()) as $index => $key) {
            $previous = $position[$key] ?? $previous;
            $rank[$key] = [$previous, $index];
        }
        // Modules in the sidebar's order of navigation groups, then each module's groups by their first page.
        $modules = array_flip(array_map(fn ($group) => is_string($group) ? $group : (string) $group->getLabel(),
            array_values(Filament::getPanel('admin')->getNavigationGroups())));
        $moduleRank = fn (string $group) => $modules[explode(' - ', $group)[0]] ?? PHP_INT_MAX;

        return collect(self::pages())
            ->sortBy(fn (array $page, string $key) => $rank[$key])
            ->groupBy(fn (array $page) => $page[1], preserveKeys: true)
            ->sortBy(fn ($pages, string $group) => [$moduleRank($group), $rank[$pages->keys()->first()]])
            ->map(fn ($pages) => $pages->map(fn (array $page) => $page[0])->all())
            ->all();
    }
}
