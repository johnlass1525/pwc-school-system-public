<?php

namespace Tests\Feature\Students;

use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Models\Student;
use Tests\Feature\Registrar\RegistrarTestCase;

class StudentClassAttendanceTest extends RegistrarTestCase
{
    public function test_class_attendance_displays_all_subject_marks_for_each_day_together(): void
    {
        $student = Student::factory()->create();
        $teacher = $this->userWithRole('teacher');
        $level = $this->level('COL1');
        $section = $this->section($level);
        $enrollment = $student->enrollments()->create([
            'term_id' => $this->firstSem->id, 'grade_level_id' => $level->id, 'section_id' => $section->id,
        ]);
        $secondSemester = $this->year->terms()->create(['type' => TermType::SecondSemester]);
        $student->enrollments()->create(['term_id' => $secondSemester->id, 'grade_level_id' => $level->id, 'section_id' => $section->id]);

        foreach (['ATT101' => 'Algorithms', 'ATT102' => 'Databases'] as $code => $name) {
            $subject = Subject::query()->create(['code' => $code, 'name' => $name, 'department' => Department::College]);
            $line = $enrollment->subjects()->create(['subject_id' => $subject->id]);
            $meeting = ClassSchedule::query()->create([
                'term_id' => $this->firstSem->id, 'section_id' => $section->id, 'subject_id' => $subject->id,
                'component' => $code === 'ATT101' ? 'lec' : 'lab', 'days' => ['T'],
                'time_from' => $code === 'ATT101' ? '08:00' : '13:00', 'time_to' => $code === 'ATT101' ? '09:00' : '14:00',
            ]);
            $offsets = $code === 'ATT101' ? range(0, 25) : [1];
            foreach ($offsets as $offset) {
                FacultyAttendance::query()->create([
                    'class_schedule_id' => $meeting->id, 'enrollment_subject_id' => $line->id, 'recorded_by' => $teacher->id,
                    'attendance_date' => $this->year->starts_on->copy()->addDays($offset)->toDateString(),
                    'status' => $code === 'ATT102' ? 'late' : 'present',
                ]);
            }
        }

        $filters = [
            'screen' => StudentPortalPage::ClassAttendance->value,
            'school_year' => $this->year->id,
            'semester' => $this->firstSem->id,
        ];
        $this->actingAs($student, 'student');
        $response = $this->get(route('student-portal.page', $filters));
        $response->assertOk()
            ->assertSeeInOrder(['Friday, Jul 10, 2026', 'ATT101 · Algorithms', 'Tuesday, Jun 16, 2026',
                'ATT101 · Algorithms', 'ATT102 · Databases', 'Lab · 1:00 PM–2:00 PM', 'Late'])
            ->assertSee('Page 1 of 2')
            ->assertDontSee('Monday, Jun 15, 2026');
        $days = $response->viewData('attendance');
        $this->assertSame(26, $days->total());
        $this->assertCount(2, $days->getCollection()->last()['marks']);

        $this->get($days->nextPageUrl())->assertOk()
            ->assertSee(['Monday, Jun 15, 2026', 'ATT101 · Algorithms', 'Present', 'Page 2 of 2'])
            ->assertDontSee('ATT102');
        $this->get(route('student-portal.page', [...$filters, 'semester' => $secondSemester->id]))
            ->assertOk()->assertSee('There is no recorded class attendance for this enrollment.')
            ->assertDontSee('ATT101');
    }
}
