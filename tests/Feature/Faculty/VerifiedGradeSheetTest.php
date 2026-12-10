<?php

namespace Tests\Feature\Faculty;

use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Faculty\Services\FacultyClassroom;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class VerifiedGradeSheetTest extends RegistrarTestCase
{
    public function test_faculty_cannot_change_any_period_of_a_verified_class(): void
    {
        $teacher = $this->userWithRole('teacher');
        $registrar = $this->userWithRole('registrar');
        $level = $this->level('COL1');
        $section = $this->section($level);
        $subject = Subject::query()->create(['code' => 'LOCK101', 'name' => 'Test subject', 'department' => Department::College, 'units' => 3]);
        $this->assignInstructor($teacher, $section, $subject, $this->firstSem);
        $class = ClassSchedule::query()->where('subject_id', $subject->id)->sole();
        $enrollment = Student::factory()->create()->enrollments()->create([
            'term_id' => $this->firstSem->id, 'section_id' => $this->section($level, 'Home')->id, 'grade_level_id' => $level->id,
        ]);
        $line = $enrollment->subjects()->create(['subject_id' => $subject->id, 'section_id' => $section->id]);
        $classroom = app(FacultyClassroom::class);
        $originalGrade = (string) $this->collegePercent(1.75);
        $classroom->saveGrade($teacher, $class->id, $line->id, 'prelim', $originalGrade, null);

        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');
        $action = TestAction::make('saveGrades')->table();
        $changedGrade = (string) $this->collegePercent(2.00);
        $page = Livewire::withQueryParams(['screen' => FacultyPage::Grades->value])->test(FacultyWorkspace::class)
            ->set('data.section_id', $section->id)->set('data.class_id', $class->id)
            ->assertActionVisible($action)
            ->set("grades.{$line->id}", $changedGrade)
            ->mountAction($action);

        $sheets = app(GradeSheetService::class);
        foreach (['midterm', 'final'] as $period) { // College sheets are verified once every period is graded
            app(GradingService::class)->encode($line, $period, $originalGrade);
        }
        $sheets->verify($sheets->sheetFor($line, 'prelim'), $registrar);
        $this->assertSame(GradeSheetStatus::Verified, $sheets->sheetForClass($class, 'prelim')?->status);
        $page->fillForm(['change_reason' => 'A correction from an open form'])->callMountedAction();
        $this->assertSame((float) $originalGrade, (float) $line->gradeFor('prelim')->grade);

        $lockedPage = Livewire::withQueryParams(['screen' => FacultyPage::Grades->value])->test(FacultyWorkspace::class)
            ->set('data.section_id', $section->id)->set('data.class_id', $class->id);
        $this->assertSame(GradeSheetStatus::Verified, $lockedPage->instance()->selectedGradeSheet()?->status);
        $this->assertTrue(str_contains($lockedPage->html(), 'The Registrar verified this grade sheet. Grades are locked.'));
        // The class is verified as a whole: every period is locked.
        $lockedPage->assertActionHidden($action)->set('data.period', 'midterm')->assertActionHidden($action);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('grade sheet is Verified');
        $classroom->saveGrade($teacher, $class->id, $line->id, 'prelim', $changedGrade, 'Attempt to change verified grade');
    }
}
