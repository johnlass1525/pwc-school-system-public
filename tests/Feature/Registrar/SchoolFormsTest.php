<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\ShsSubjectType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Sections\Pages\ViewSection;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\SchoolFormService;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Filament\Resources\Students\Pages\ViewStudent;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** DepEd school forms: SF1 School Register, SF9 Report Card, SF10 Permanent Record. */
class SchoolFormsTest extends RegistrarTestCase
{
    private function forms(): SchoolFormService
    {
        return app(SchoolFormService::class);
    }

    /** @param  array<string, int>  $finals  subject code => the grade of every quarter */
    private function graded(Enrollment $enrollment, array $finals): Enrollment
    {
        foreach ($enrollment->subjects()->with('subject')->get() as $line) {
            foreach (array_keys(app(GradingService::class)->periods($line->enrollment->gradeLevel->department, $this->year->id)) as $q) {
                app(GradingService::class)->encode($line->fresh(), $q, $finals[$line->subject->code]);
            }
        }

        return $enrollment->fresh();
    }

    private function grade7(): Section
    {
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, ['ENG7', 'MATH7', 'MUSIC7', 'PE7']);
        Subject::query()->whereIn('code', ['MUSIC7', 'PE7'])->update(['subject_group' => 'MAPEH']);

        return tap($this->section($g7, 'Sampaguita'), fn (Section $s) => $s->update(['adviser_name' => 'Maria Santos']));
    }

    public function test_sf1_lists_the_section_boys_first_with_the_learner_information(): void
    {
        $section = $this->grade7();
        $service = app(EnrollmentService::class);
        $girl = Student::factory()->create(['last_name' => 'Abad', 'first_name' => 'Ana', 'middle_name' => null, 'sex' => Sex::Female, 'lrn' => '123456789012',
            'birthdate' => '2014-06-10', 'mother_tongue' => 'Bisaya', 'religion' => 'Roman Catholic', 'ethnic_group' => 'Bagobo',
            'house_street' => '12 Rizal St.', 'barangay' => 'Poblacion', 'city' => 'Davao City', 'province' => 'Davao del Sur',
            'entry_status' => EntryStatus::Transferee, 'entry_term_id' => $this->fullYear->id]);
        $boy = Student::factory()->create(['last_name' => 'Zamora', 'first_name' => 'Ben', 'suffix' => 'Jr.', 'middle_name' => 'Cruz', 'sex' => Sex::Male, 'birthdate' => '2013-01-15']);
        $mother = Guardian::query()->create(['last_name' => 'Reyes', 'first_name' => 'Liza', 'contact_no' => '09171234567']);
        $girl->guardians()->attach($mother->id, ['relationship' => GuardianRelationship::Mother, 'is_primary' => true]);
        $service->enroll($girl, $this->fullYear, $this->level('G7'), null, $section);
        $service->enroll($boy, $this->fullYear, $this->level('G7'), null, $section);

        $sf1 = $this->forms()->sf1($section, $this->fullYear);

        $this->assertSame(['ZAMORA, BEN JR., CRUZ', 'ABAD, ANA'], $sf1['learners']->pluck('name')->all());
        $this->assertSame('2026-06-05', $sf1['ageAsOf']->toDateString()); // first Friday of June 2026
        $ana = $sf1['female']->sole();
        $this->assertSame(['F', 11, 'Bisaya', 'Bagobo', 'Poblacion', 'REYES, LIZA', '09171234567', 'T/I'],
            [$ana['sex'], $ana['age'], $ana['mother_tongue'], $ana['ethnic_group'], $ana['barangay'], $ana['mother'], $ana['contact'], $ana['remarks']]);
        $this->assertSame(13, $sf1['male']->sole()['age']);

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(route('documents.sf1', ['section' => $section, 'term' => $this->fullYear]))->assertOk()->assertHeader('content-type', 'application/pdf');
        Livewire::test(ViewSection::class, ['record' => $section->getRouteKey()])
            ->assertActionVisible('printSf1')->assertActionVisible('printSf9');
    }

    public function test_sf9_and_sf10_for_junior_high(): void
    {
        $section = $this->grade7();
        $student = Student::factory()->create(['last_school' => 'Davao Central Elementary', 'last_school_deped_id' => '128001',
            'last_school_average' => 91.5, 'lrn' => '111122223333']);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G7'), null, $section);
        $enrollment = $this->graded($enrollment, ['ENG7' => 90, 'MATH7' => 85, 'MUSIC7' => 88, 'PE7' => 92]);

        $sf9 = $this->forms()->sf9($enrollment);
        $this->assertSame('jhs', $sf9['level']);
        $this->assertSame(89.0, $sf9['average']); // (90 + 85 + 88 + 92) / 4 = 88.75
        $this->assertSame(['ENG7', 'MATH7', 'MUSIC7', 'PE7'], $sf9['rows']->pluck('code')->all());
        $this->assertSame('MAPEH', $sf9['rows'][2]['group']);
        $this->assertSame('Jun', $sf9['months'][0]);

        $sf10 = $this->forms()->sf10($student, 'jhs');
        $this->assertCount(1, $sf10['records']);
        $this->assertSame('Grade 8', $sf10['nextGrade']);
        $this->assertSame([true, '91.50', 'Davao Central Elementary', '128001'],
            [$sf10['eligibility']['completer'], (string) $sf10['eligibility']['average'], $sf10['eligibility']['school'], $sf10['eligibility']['school_id']]);
        $this->assertSame(['jhs' => 'SF10-JHS (Junior High)'], $this->forms()->sf10Levels($student));

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(route('documents.sf9', $enrollment))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('documents.section-sf9', ['section' => $section, 'term' => $this->fullYear]))->assertOk();
        $this->get(route('documents.sf10', ['student' => $student, 'level' => 'jhs']))->assertOk()->assertHeader('content-type', 'application/pdf');
        Livewire::test(ViewStudent::class, ['record' => $student->getRouteKey()])
            ->assertActionVisible('sf10_jhs')->assertActionHidden('sf10_shs');

        $this->actingAs($this->userWithRole('cashier'));
        $this->get(route('documents.sf10', ['student' => $student, 'level' => 'jhs']))->assertForbidden();
    }

    public function test_senior_high_forms_split_the_semesters_with_subject_types(): void
    {
        $stem = $this->program('STEM', Department::SeniorHigh);
        $curriculum = $this->curriculum($this->level('G11'), TermType::FirstSemester, ['ORALCOM', 'PRECAL'], $stem);
        $this->curriculum($this->level('G11'), TermType::SecondSemester, ['STATS'], $stem, $curriculum);
        Subject::query()->whereIn('code', ['ORALCOM', 'STATS'])->update(['shs_type' => ShsSubjectType::Core]);
        Subject::query()->where('code', 'PRECAL')->update(['shs_type' => ShsSubjectType::Specialized]);
        $student = Student::factory()->create(['program_id' => $stem->id, 'curriculum_id' => $curriculum->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G11'), $stem);
        $enrollment = $this->graded($enrollment, ['ORALCOM' => 90, 'PRECAL' => 87, 'STATS' => 80]);

        $sf9 = $this->forms()->sf9($enrollment);
        $first = $sf9['semesters']['first_semester'];
        $this->assertSame(['ORALCOM', 'PRECAL'], $first['rows']->pluck('code')->all());
        $this->assertSame(['Core', 'Specialized'], $first['rows']->pluck('type')->all());
        $this->assertSame(89.0, $first['average']); // (90 + 87) / 2 = 88.5
        $this->assertSame(['STATS'], $sf9['semesters']['second_semester']['rows']->pluck('code')->all());

        $sf10 = $this->forms()->sf10($student, 'shs');
        $this->assertSame('STEM', $sf10['shsTrack']);
        $this->assertSame('Grade 12', $sf10['nextGrade']);

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(route('documents.sf10', ['student' => $student, 'level' => 'shs']))->assertOk();
        $this->get(route('documents.sf9', $enrollment))->assertOk();
    }

    public function test_college_has_no_deped_forms(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['GE1'], $bsit);
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsit);
        $this->assertSame(EnrollmentStatus::Enrolled, $enrollment->status);

        $this->actingAs($this->userWithRole('registrar'));
        $this->get(route('documents.sf9', $enrollment))->assertNotFound();
        $this->assertSame([], $this->forms()->sf10Levels($enrollment->student));
    }
}
