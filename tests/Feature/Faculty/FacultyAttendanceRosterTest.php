<?php

namespace Tests\Feature\Faculty;

use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Filament\Pages\FacultyWorkspace;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Models\Student;
use Dom\HTMLDocument;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class FacultyAttendanceRosterTest extends RegistrarTestCase
{
    public function test_attendance_lists_the_assigned_subject_roster_with_a_status_dropdown_per_student(): void
    {
        $teacher = $this->userWithRole('teacher');
        $level = $this->level('COL1');
        $section = $this->section($level, 'A');
        $otherSection = $this->section($level, 'B');
        $subject = Subject::query()->create(['code' => 'ATT101', 'name' => 'Class attendance', 'department' => Department::College, 'units' => 3]);
        $this->assignInstructor($teacher, $section, $subject, $this->firstSem);
        $class = ClassSchedule::query()->where('subject_id', $subject->id)->sole();

        $regular = $this->enrollInSubject('Santos', $section, $subject);
        $transferred = $this->enrollInSubject('Reyes', $otherSection, $subject, $section);
        $this->enrollInSubject('Dela Cruz', $otherSection, $subject);
        $date = today()->subDay()->toDateString();
        FacultyAttendance::query()->create([
            'class_schedule_id' => $class->id, 'enrollment_subject_id' => $transferred->id,
            'recorded_by' => $teacher->id, 'attendance_date' => $date, 'status' => 'present',
        ]);

        $this->actingAs($teacher, 'faculty');
        Filament::setCurrentPanel('faculty');
        $page = Livewire::withQueryParams(['screen' => FacultyPage::Attendance->value])->test(FacultyWorkspace::class)
            ->set('data.class_id', $class->id)->set('data.attendance_date', $date)
            ->assertSet("data.attendance.{$transferred->id}", 'present');

        $document = HTMLDocument::createFromString($page->html(), LIBXML_NOERROR);
        $table = $document->querySelector('table[aria-label="Class attendance roster"]');
        $this->assertNotNull($table);
        $headings = $table->querySelectorAll('thead th');
        $this->assertSame(['Student Name', 'Attendance Status'], array_map(fn ($heading): string => trim($heading->textContent), iterator_to_array($headings)));
        $rows = $table->querySelectorAll('tbody tr');
        $this->assertCount(2, $rows);
        foreach ([$transferred, $regular] as $index => $line) {
            $row = $rows->item($index);
            $this->assertStringStartsWith($line->enrollment->student->full_name, trim($row->querySelector('th[scope="row"]')->textContent));
            $select = $row->querySelector('td select');
            $this->assertNotNull($select);
            $this->assertSame("data.attendance.{$line->id}", $select->getAttribute('wire:model'));
            $this->assertNotNull($select->querySelector('option[value="late"]'));
        }

        $page->set("data.attendance.{$regular->id}", 'late')->call('save')
            ->assertHasNoFormErrors()->assertNotified('Attendance saved');
        $this->assertDatabaseHas('faculty_attendance', [
            'class_schedule_id' => $class->id, 'enrollment_subject_id' => $regular->id,
            'attendance_date' => $date, 'status' => 'late',
        ]);
        $this->assertDatabaseHas('faculty_attendance', [
            'class_schedule_id' => $class->id, 'enrollment_subject_id' => $transferred->id,
            'attendance_date' => $date, 'status' => 'present',
        ]);
    }

    private function enrollInSubject(string $lastName, Section $homeSection, Subject $subject, ?Section $assignedSection = null): EnrollmentSubject
    {
        return Student::factory()->create(['last_name' => $lastName])->enrollments()->create([
            'term_id' => $this->firstSem->id, 'section_id' => $homeSection->id, 'grade_level_id' => $homeSection->grade_level_id,
        ])->subjects()->create(['subject_id' => $subject->id, 'section_id' => $assignedSection?->id]);
    }
}
