<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\ListSchoolYears;
use App\Modules\Registrar\Models\DepartmentSignatory;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Registrar\Services\SignatoryService;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** Each department's head (Principal / Dean) and registrar sign its printed documents. */
class SignatoriesTest extends RegistrarTestCase
{
    public function test_registrar_sets_signatories_per_department(): void
    {
        config(['school.principal_name' => 'School Principal', 'school.registrar_name' => 'School Registrar']);
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(ListSchoolYears::class)
            ->callAction('signatories', data: [
                'college' => ['head_title' => 'Dean, College of IT', 'head_name' => 'Dr. Ana Cruz', 'registrar_name' => 'Ms. College Registrar'],
                'junior_high' => ['head_title' => 'Principal', 'head_name' => 'Mr. Jose Rizal', 'registrar_name' => ''],
            ])
            ->assertHasNoActionErrors();

        $service = app(SignatoryService::class);
        $this->assertSame(['head_title' => 'Dean, College of IT', 'head_name' => 'Dr. Ana Cruz', 'registrar_name' => 'Ms. College Registrar'], $service->for(Department::College));
        // A blank registrar uses the school-wide one; an untouched department uses the school-wide principal.
        $this->assertSame('School Registrar', $service->for(Department::JuniorHigh)['registrar_name']);
        $this->assertSame(['head_title' => 'Principal', 'head_name' => 'School Principal'], array_slice($service->for(Department::Elementary), 0, 2));
        $this->assertTrue(DepartmentSignatory::query()->where('department', Department::College)->sole()->audits()->exists());
    }

    public function test_documents_print_the_department_signatories(): void
    {
        DepartmentSignatory::query()->updateOrCreate(['department' => Department::JuniorHigh], ['head_title' => 'JHS Principal', 'head_name' => 'Mr. Jose Rizal', 'registrar_name' => 'Ms. Basic Ed Registrar']);
        DepartmentSignatory::query()->updateOrCreate(['department' => Department::College], ['head_title' => 'Dean', 'head_name' => 'Dr. Ana Cruz', 'registrar_name' => 'Ms. College Registrar']);

        $student = Student::factory()->create();
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->fullYear, $this->level('G9'));
        $documents = app(DocumentService::class);
        $issuance = $documents->issue(DocumentType::EnrollmentCertificate, $student, $enrollment, null, null);
        $html = view($issuance->type->view(), [...$documents->issuanceData($issuance), 'school' => $documents->school()])->render();
        $this->assertStringContainsString('Ms. Basic Ed Registrar', $html);
        $this->assertStringNotContainsString('Ms. College Registrar', $html);

        $moral = $documents->issue(DocumentType::GoodMoral, $student, null, null, null);
        $html = view($moral->type->view(), [...$documents->issuanceData($moral), 'school' => $documents->school()])->render();
        $this->assertStringContainsString('Mr. Jose Rizal', $html);
        $this->assertStringContainsString('JHS Principal', $html);

        // College report card (grade slip): the college registrar and dean.
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $college = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsit);
        $html = view('registrar::pdf.report-cards', ['cards' => [app(ReportCardService::class)->build($college)], 'school' => $documents->school()])->render();
        $this->assertStringContainsString('Dr. Ana Cruz', $html);
        $this->assertStringContainsString('Ms. College Registrar', $html);
    }
}
