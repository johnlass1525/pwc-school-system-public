<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\DocumentService;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Students\Models\Student;

/** Academic honors on the report card (DepEd Order No. 36, s. 2016), from the general average. */
class HonorsTest extends RegistrarTestCase
{
    /** @param array<string, int> $finals subject code => grade for every quarter */
    private function grade7(array $finals): Enrollment
    {
        $g7 = $this->level('G7');
        $this->curriculum($g7, TermType::FullYear, array_keys($finals));
        $enrollment = app(EnrollmentService::class)->enroll(Student::factory()->create(), $this->fullYear, $g7);
        foreach ($enrollment->subjects()->with('subject')->get() as $line) {
            foreach (['q1', 'q2', 'q3', 'q4'] as $q) {
                app(GradingService::class)->encode($line, $q, $finals[$line->subject->code]);
            }
        }

        return $enrollment;
    }

    public function test_honor_follows_the_general_average(): void
    {
        $grading = app(GradingService::class);
        $this->assertSame('With Highest Honors', $grading->honor(98.0, Department::JuniorHigh, false));
        $this->assertSame('With High Honors', $grading->honor(95.0, Department::Elementary, false));
        $this->assertSame('With Honors', $grading->honor(90.0, Department::SeniorHigh, false));
        $this->assertNull($grading->honor(89.0, Department::JuniorHigh, false));
        $this->assertNull($grading->honor(96.0, Department::JuniorHigh, true), 'A failed subject: no honor');
        $this->assertNull($grading->honor(96.0, Department::Preschool, false));
        $this->assertNull($grading->honor(1.25, Department::College, false), 'College honors follow the school\'s own rules');
    }

    public function test_report_card_prints_the_honor(): void
    {
        $card = app(ReportCardService::class)->build($this->grade7(['MATH7' => 96, 'ENG7' => 95, 'SCI7' => 95]));

        $this->assertSame(95.0, $card['average']);
        $this->assertSame('With High Honors', $card['honor']);
        $html = view('registrar::pdf.report-cards', ['cards' => [$card], 'school' => app(DocumentService::class)->school()])->render();
        $this->assertStringContainsString('Academic Honor', $html);
        $this->assertStringContainsString('With High Honors', $html);
    }
}
