<?php

namespace Tests\Feature\Accounting;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use Database\Seeders\CollegeOtherCharges20262027Seeder;
use Tests\Feature\Registrar\RegistrarTestCase;

/** College other charges 2026-2027 per course, regular and evening, with hands-on fees and the old list's ticks. */
class CollegeOtherChargesTest extends RegistrarTestCase
{
    private function course(string $code, string $name, ?string $major = null): Program
    {
        return Program::query()->create(['code' => $code, 'name' => $name, 'major' => $major, 'department' => Department::College]);
    }

    /** @return array{0: int, 1: float} number of active other charges and their total */
    private function charges(?Program $program): array
    {
        $fees = Fee::query()->where('category', FeeCategory::OtherCharge)->where('is_active', true)
            ->where('program_id', $program?->id)->when(! $program, fn ($q) => $q->where('department', Department::College))->get();

        return [$fees->count(), round((float) $fees->sum('amount'), 2)];
    }

    private function fee(Program $program, string $name): Fee
    {
        return Fee::query()->where('program_id', $program->id)->where('category', FeeCategory::OtherCharge)->where('name', $name)->sole();
    }

    public function test_each_course_gets_its_own_other_charges_with_hands_on_fees_and_parameters(): void
    {
        $bsit = $this->course('BSIT', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY');
        $evening = $this->course('BSIT - EP', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)');
        $bsed = $this->course('BSEd', 'Bachelor of Secondary Education');
        $daa = $this->course('DP-DAA', 'DIPLOMA IN DIGITAL ANIMATION ARTS');
        $other = $this->course('NEW-C', 'A COURSE NOT IN THE OLD LIST');
        $old = Fee::query()->create(['school_year_id' => $this->year->id, 'category' => FeeCategory::OtherCharge, 'name' => 'Old COR fee',
            'basis' => FeeBasis::Fixed, 'amount' => 75, 'department' => Department::College]);

        $this->seed(CollegeOtherCharges20262027Seeder::class);
        $this->seed(CollegeOtherCharges20262027Seeder::class); // safe to re-run

        $this->assertSame([13, 4763.0], $this->charges(null)); // "All courses" College list
        $this->assertSoftDeleted($old);
        $this->assertSame([70, 101374.0], $this->charges($bsit));
        $this->assertSame([64, 91232.0], $this->charges($evening));
        $this->assertSame([42, 32510.0], $this->charges($bsed)); // its majors' list (BSED:::MATHEMATICS)
        $this->assertSame([1, 150.0], $this->charges($daa)); // only Purposive Communication
        $this->assertSame([0, 0.0], $this->charges($other)); // no list: uses the "All courses" list

        // The old list's ticks and columns.
        $foreign = $this->fee($bsit, 'Foreign Students Fee');
        $this->assertSame(['1100.00', true, true], [$foreign->amount, $foreign->foreign_only, $foreign->yearly]);
        $this->assertSame(FeeChargeTo::New, $this->fee($bsit, 'I.D Fee')->charge_to);
        $graduation = $this->fee($bsit, 'Graduation Fee');
        $this->assertSame([$this->level('COL4')->id, TermType::FirstSemester, true], [$graduation->grade_level_id, $graduation->term_type, $graduation->yearly]);
        $handsOn = $this->fee($bsit, 'Introduction to computing');
        $this->assertSame([FeeBasis::PerSubject, 'Introduction to Computing', '2150.00'], [$handsOn->basis, $handsOn->subject_category, $handsOn->amount]);

        // Assessment: the hands-on fee is charged for a carried subject of its category.
        $curriculum = $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        Subject::query()->where('code', 'ITCC 001')->update(['category' => 'Introduction to Computing']);
        $student = Student::factory()->create(['curriculum_id' => $curriculum->id, 'program_id' => $bsit->id]);
        $enrollment = app(EnrollmentService::class)->enroll($student, $this->firstSem, $this->level('COL1'), $bsit);
        $lines = collect(app(AssessmentService::class)->compute($enrollment)['lines'])->where('category', FeeCategory::OtherCharge);
        $this->assertTrue($lines->contains(fn ($l) => str_starts_with($l['description'], 'Introduction to computing') && (float) $l['amount'] === 2150.0));
        $this->assertFalse($lines->contains(fn ($l) => $l['description'] === 'Foreign Students Fee')); // not a foreign student
        $this->assertFalse($lines->contains(fn ($l) => $l['description'] === 'Graduation Fee')); // 4th year only
    }
}
