<?php

namespace Tests\Feature\Registrar;

use App\Models\User;
use App\Modules\Accounts\Filament\Pages\AccountAccessChanges;
use App\Modules\Accounts\Filament\Pages\FinalGradeModification;
use App\Modules\Accounts\Services\AccountActivity;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class SystemTrackingTest extends RegistrarTestCase
{
    public function test_final_grade_tracking_reads_changes_to_the_final_subject_grade(): void
    {
        $this->actingAs($registrar = $this->userWithRole('super_admin'));
        $student = Student::factory()->create(['last_name' => 'Tracked Student']);
        $line = $this->subjectLine($student, $this->firstSem, 'TRACK 101');
        $grading = app(GradingService::class);
        $sheets = app(GradeSheetService::class);

        $this->travelTo(Carbon::parse('2026-12-08 10:00'));
        foreach (['prelim', 'midterm', 'final'] as $period) {
            $grading->encode($line, $period, 2.00, $registrar);
        }
        $firstFinal = $this->finalAudits($line)->sole();

        $this->travelTo(Carbon::parse('2026-12-09 10:00'));
        $sheets->modify($line, 'final', 3.00, 'Verified correction', 'Dean', $registrar);
        $updatedFinal = $this->finalAudits($line)->latest('id')->firstOrFail();
        $examGrade = Audit::query()->where('auditable_type', Grade::class)->where('event', 'updated')->sole();

        $this->travelTo(Carbon::parse('2026-12-10 10:00'));
        $grading->markIncomplete($line->refresh());
        $clearedFinal = $this->finalAudits($line)->latest('id')->firstOrFail();
        $sheets->convertIncomplete($line->refresh(), 'INC deadline passed', $registrar);
        $resolvedInc = $this->finalAudits($line)->latest('id')->firstOrFail();
        $summer = $this->year->terms()->create(['type' => TermType::Summer]);
        $other = $this->subjectLine(Student::factory()->create(), $summer, 'SUMMER 210');
        $other->update(['final_grade' => 1.25]);
        $other->update(['final_grade' => 1.50]);
        $otherFinal = $this->finalAudits($other)->latest('id')->firstOrFail();
        $line->enrollment->delete();

        Livewire::test(FinalGradeModification::class)
            ->assertCanSeeTableRecords([$updatedFinal, $clearedFinal, $resolvedInc, $otherFinal])
            ->assertCanNotSeeTableRecords([$firstFinal, $examGrade])
            ->assertTableColumnStateSet('previous_final', '2.00', $updatedFinal)
            ->assertTableColumnStateSet('updated_final', '2.25', $updatedFinal)
            ->assertTableColumnStateSet('updated_final', 'INC', $clearedFinal)
            ->assertTableColumnStateSet('previous_final', 'INC', $resolvedInc)
            ->assertTableColumnStateSet('student_name', $student->full_name, $updatedFinal)
            ->assertTableColumnStateSet('user.name', $registrar->name, $updatedFinal)
            ->filterTable('school_year', $this->year->id)
            ->filterTable('semester', TermType::FirstSemester->value)
            ->assertCanNotSeeTableRecords([$otherFinal])
            ->searchTable($student->student_no)
            ->filterTable('date', ['from' => '2026-12-09', 'to' => '2026-12-09'])
            ->assertCanSeeTableRecords([$updatedFinal])
            ->assertCanNotSeeTableRecords([$clearedFinal, $resolvedInc, $otherFinal]);
    }

    public function test_account_access_tracking_uses_existing_access_audits_and_excludes_sign_ins(): void
    {
        $this->actingAs($admin = $this->userWithRole('super_admin'));
        $accounts = app(AccountService::class);
        $this->travelTo(Carbon::parse('2026-12-08 10:00'));
        $staff = $accounts->create($admin, ['username' => 'tracked.staff', 'name' => 'Tracked Staff', 'password' => 'example-password'], ['teacher']);
        $oldRole = Audit::query()->where('auditable_type', User::class)->where('auditable_id', $staff->id)
            ->where('event', 'sync')->whereJsonContainsKey('new_values->roles')->sole();

        $this->travelTo(Carbon::parse('2026-12-09 10:00'));
        $accounts->update($admin, $staff, ['username' => $staff->username, 'name' => $staff->name], ['registrar'],
            pages: ['accounts.system_tracking.final_grade_modification']);
        $accounts->setValidity($admin, $staff, ['valid_from' => '2026-12-01', 'valid_until' => '2026-12-31']);
        $accounts->setActive($admin, $staff, false);
        $accounts->resetPassword($staff, 'replacement-password');
        app(AccountActivity::class)->recordSignIn($staff);

        $logs = Audit::query()->where('auditable_type', User::class)->where('auditable_id', $staff->id);
        $changedRole = (clone $logs)->where('event', 'sync')->whereJsonContainsKey('old_values->roles')->latest('id')->firstOrFail();
        $permission = (clone $logs)->where('event', 'sync')->whereJsonContainsKey('new_values->permissions')->sole();
        $validity = (clone $logs)->whereJsonContainsKey('new_values->valid_until')->sole();
        $activation = (clone $logs)->where('event', 'updated')->whereJsonContainsKey('new_values->is_active')->sole();
        $signIn = (clone $logs)->where('event', AccountActivity::SIGNED_IN)->sole();
        $reset = (clone $logs)->where('event', 'password_reset')->sole();

        Livewire::test(AccountAccessChanges::class)->searchTable($staff->username)
            ->filterTable('date', ['from' => '2026-12-09', 'to' => '2026-12-09'])
            ->assertCanSeeTableRecords([$changedRole, $permission, $validity, $activation])
            ->assertCanNotSeeTableRecords([$oldRole, $signIn, $reset])
            ->assertTableColumnStateSet('previous', ['Teacher'], $changedRole)
            ->assertTableColumnStateSet('updated', ['Registrar'], $changedRole)
            ->assertTableColumnStateSet('updated', ['Final Grade Modification'], $permission)
            ->assertTableColumnStateSet('updated', ['Inactive'], $activation);
    }

    public function test_final_grade_tracking_permission_does_not_grant_other_access(): void
    {
        $viewer = User::factory()->create()->givePermissionTo('page.accounts.system_tracking.final_grade_modification');
        $this->actingAs($viewer);
        $this->get(FinalGradeModification::getUrl())->assertOk()->assertSee('System Tracking')->assertDontSee('Account Access Changes');
        $this->get(AccountAccessChanges::getUrl())->assertForbidden();
        $this->assertFalse($viewer->can('registrar.verify_grades'));
    }

    public function test_account_access_tracking_permission_does_not_grant_other_access(): void
    {
        $viewer = User::factory()->create()->givePermissionTo('page.accounts.system_tracking.account_access_changes');
        $this->actingAs($viewer);
        $this->get(AccountAccessChanges::getUrl())->assertOk()->assertSee('System Tracking')->assertDontSee('Final Grade Modification');
        $this->get(FinalGradeModification::getUrl())->assertForbidden();
        $this->assertFalse($viewer->can('accounts.manage'));
    }

    private function subjectLine(Student $student, Term $term, string $code): EnrollmentSubject
    {
        $level = $this->level('COL1');
        $section = $this->section($level, $code);
        $enrollment = $student->enrollments()->create(['term_id' => $term->id, 'grade_level_id' => $level->id, 'section_id' => $section->id]);
        $subject = Subject::query()->create(['code' => $code, 'name' => $code, 'department' => Department::College, 'units' => 3]);

        return $enrollment->subjects()->create(['subject_id' => $subject->id]);
    }

    /** @return Builder<Audit> */
    private function finalAudits(EnrollmentSubject $line): Builder
    {
        return Audit::query()->where('auditable_type', EnrollmentSubject::class)->where('auditable_id', $line->id)
            ->where('event', 'updated')->whereJsonContainsKey('new_values->final_grade');
    }
}
