<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Registrar\Models\EntranceData;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** Registrar > Entrance Data: schools attended, admission date, documents presented and Form 17 data. */
class EntranceDataTest extends RegistrarTestCase
{
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $program = $this->program('BSIT', Department::College);
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['IT101'], $program);
        $this->student = Student::factory()->create(['first_name' => 'Juan', 'middle_name' => 'Santos', 'last_name' => 'Cruz', 'suffix' => null,
            'program_id' => $program->id, 'curriculum_id' => $curriculum->id, 'entry_term_id' => $this->firstSem->id, 'admitted_on' => '2026-06-01']);
        app(EnrollmentService::class)->enroll($this->student, $this->firstSem, $this->level('COL1'), $program);
    }

    public function test_records_a_students_entrance_data(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(EntranceDataPage::class)->assertOk()->assertDontSee('Educational Data');

        // Linkable by ?student= (asserted on the first render: updates escape "/").
        Livewire::withQueryParams(['student' => $this->student->id])->test(EntranceDataPage::class)
            ->assertSeeInOrder(['Entrance Data not found.', 'Student name', 'CRUZ, JUAN SANTOS', 'Year', '1st Year College', 'Course/Major', 'BSIT',
                'Educational Data', 'Elementary', 'Secondary', 'College', 'Entrance Data', 'Admission Date', 'Documents Presented',
                'Please set the requirements for the course and school year of entry', 'Remarks', 'Form 17 Data', 'Primary', 'Intermediate', 'Secondary'])
            ->assertSet('entrance.admission_date', '2026-06-01')
            ->fillForm([
                'elementary_school' => 'Bonifacio Elementary School',
                'secondary_school' => 'Rizal National High School',
                'college_school' => 'N/A',
                'remarks' => 'Complete credentials',
                'primary_school' => 'Bonifacio Elementary School', 'primary_from' => 2008, 'primary_to' => 2012,
                'intermediate_school' => 'Bonifacio Elementary School', 'intermediate_from' => 2012, 'intermediate_to' => 2014,
                'secondary_from' => 2014, 'secondary_to' => 2020,
            ], 'entranceForm')
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified('Entrance data saved');

        $entrance = EntranceData::query()->sole();
        $this->assertSame($this->student->id, $entrance->student_id);
        $this->assertSame('Bonifacio Elementary School', $entrance->elementary_school);
        $this->assertNull($entrance->college_school);
        $this->assertSame('2026-06-01', $entrance->admission_date->toDateString());
        $this->assertSame(2014, (int) $entrance->secondary_from);
        $this->assertSame([], $entrance->documents_presented);
        $this->assertDatabaseHas('audits', ['auditable_type' => $entrance->getMorphClass(), 'auditable_id' => $entrance->id, 'event' => 'created']);

        // Saved data comes back, and the school names are suggested for the next student.
        Livewire::withQueryParams(['student' => $this->student->id])->test(EntranceDataPage::class)
            ->assertSee('Entrance Data found.')
            ->assertSet('entrance.secondary_school', 'Rizal National High School')
            ->assertSeeHtml('<option value="Rizal National High School"');
    }

    public function test_documents_presented_come_from_the_requirements_for_the_course_and_school_year(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        AdmissionRequirement::create(['name' => 'Form 138 (Report Card)', 'sort' => 1]);
        AdmissionRequirement::create(['name' => 'PSA Birth Certificate', 'department' => Department::College, 'sort' => 2]);
        AdmissionRequirement::create(['name' => 'Honorable Dismissal', 'program_id' => $this->student->program_id, 'school_year_id' => $this->firstSem->school_year_id, 'sort' => 3]);
        AdmissionRequirement::create(['name' => 'Kinder Certificate', 'department' => Department::Elementary]);
        AdmissionRequirement::create(['name' => 'Old Requirement', 'is_active' => false]);

        Livewire::withQueryParams(['student' => $this->student->id])->test(EntranceDataPage::class)
            ->assertSeeInOrder(['Form 138 (Report Card)', 'PSA Birth Certificate', 'Honorable Dismissal'])
            ->assertDontSee(['Kinder Certificate', 'Old Requirement', 'Please set the requirements'])
            ->fillForm(['documents_presented' => ['Form 138 (Report Card)', 'PSA Birth Certificate'], 'primary_from' => 2012, 'primary_to' => 2008], 'entranceForm')
            ->call('save')
            ->assertHasErrors();
        $this->assertDatabaseCount('student_entrance_data', 0);

        Livewire::withQueryParams(['student' => $this->student->id])->test(EntranceDataPage::class)
            ->fillForm(['documents_presented' => ['Form 138 (Report Card)', 'PSA Birth Certificate']], 'entranceForm')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['Form 138 (Report Card)', 'PSA Birth Certificate'], EntranceData::query()->sole()->documents_presented);
    }
}
