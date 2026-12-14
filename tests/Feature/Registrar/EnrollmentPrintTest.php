<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Reports\ClassLists;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentLists;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentSummary;
use App\Modules\Registrar\Filament\Pages\Statistics\Enrollees;
use App\Modules\Registrar\Filament\Pages\Statistics\EnrollmentComparison;
use App\Modules\Registrar\Filament\Pages\Statistics\SubjectsSchedule;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentPrintService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Models\Student;
use Livewire\Livewire;

/** Print on Enrollment > Reports and Statistics: a PDF of what the page shows, as filtered. */
class EnrollmentPrintTest extends RegistrarTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('registrar'));
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $section = $this->section($this->level('COL1'), 'BSIT 1-A', $bsit);
        $service = app(EnrollmentService::class);
        $service->enroll(Student::factory()->create(['last_name' => 'Abad', 'first_name' => 'Ana', 'sex' => Sex::Female]), $this->firstSem, $this->level('COL1'), $bsit, $section);
        $service->enroll(Student::factory()->create(['last_name' => 'Bautista', 'first_name' => 'Ben', 'sex' => Sex::Male]), $this->firstSem, $this->level('COL1'), $bsit, $section);
    }

    /** @return array<string, mixed> what the page would print */
    private function payload($page): array
    {
        return (fn () => ['title' => (string) $this->getTitle(), ...$this->printPayload()])->call($page->instance());
    }

    public function test_print_button_opens_a_pdf_of_the_filtered_report(): void
    {
        $page = Livewire::test(EnrollmentLists::class)
            ->assertActionExists('print')
            ->callAction('print')
            ->assertNotified('Printout ready');

        // Every matching row (both students), with the table's columns, and the filters as the subtitle.
        $payload = $this->payload($page);
        $this->assertSame('Enrollment lists', $payload['title']);
        $this->assertContains('Student ID', $payload['columns']);
        $this->assertCount(2, $payload['rows']);
        $names = array_column(array_column($payload['rows'], 'cells'), array_search('Name', $payload['columns'], true));
        sort($names);
        $this->assertStringStartsWith('Abad, Ana', $names[0]);
        $this->assertStringStartsWith('Bautista, Ben', $names[1]);
        $this->assertStringContainsString('2026-2027', $payload['subtitle']);

        $token = app(EnrollmentPrintService::class)->remember($payload);
        $response = $this->get(route('documents.enrollment-report', $token))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));

        // Only the person who printed it can open it.
        $this->actingAs($this->userWithRole('registrar'));
        $this->get(route('documents.enrollment-report', $token))->assertNotFound();
    }

    public function test_grouped_reports_print_their_group_titles(): void
    {
        $subject = Subject::query()->where('code', 'ITCC 001')->value('id');
        $payload = $this->payload(Livewire::test(ClassLists::class)
            ->fillForm(['include_unvalidated' => true, 'subject_id' => $subject, 'section_id' => 'all'], 'criteriaForm'));
        $this->assertNotEmpty($payload['rows']);
        $this->assertStringContainsString('ITCC 001 - ITCC 001', $payload['subtitle']);
        $this->assertStringContainsString('All sections', $payload['subtitle']);
    }

    public function test_statistics_and_summaries_print_their_view(): void
    {
        foreach ([Enrollees::class, EnrollmentComparison::class, SubjectsSchedule::class, EnrollmentSummary::class] as $class) {
            $page = Livewire::test($class);
            if ($class === EnrollmentSummary::class) {
                $page->call('generate'); // printed once the report is generated
            }
            $page->assertActionExists('print')->callAction('print')->assertNotified('Printout ready');
            $payload = $this->payload($page);
            $this->assertArrayHasKey('view', $payload, $class);
            if ($class === EnrollmentSummary::class) {
                $this->assertTrue($payload['data']['print']); // compact print layout so every year level fits
                $this->assertTrue($payload['landscape']);
            }

            $token = app(EnrollmentPrintService::class)->remember($payload);
            $this->get(route('documents.enrollment-report', $token))->assertOk();
        }

        $this->assertSame('2026-2027 · 1st Semester', $this->payload(Livewire::test(Enrollees::class))['subtitle']);
        $this->assertTrue($this->payload(Livewire::test(SubjectsSchedule::class))['landscape']);
    }
}
