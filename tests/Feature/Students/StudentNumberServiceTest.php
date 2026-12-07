<?php

namespace Tests\Feature\Students;

use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_format_is_school_year_then_4_and_3_random_digits(): void
    {
        $numbers = collect(range(1, 50))->map(fn () => app(StudentNumberService::class)->next(2026));

        $numbers->each(fn ($n) => $this->assertMatchesRegularExpression('/^26-\d{4}-\d{3}$/', $n));
        $this->assertGreaterThan(40, $numbers->unique()->count(), 'Numbers are random');
    }

    public function test_prefix_comes_from_the_current_school_year(): void
    {
        $this->travelTo('2027-02-10'); // calendar year 2027, but still SY 2026-2027
        SchoolYear::query()->create(['name' => '2026-2027', 'starts_on' => '2026-06-15', 'ends_on' => '2027-04-30', 'is_current' => true]);

        $this->assertStringStartsWith('26-', app(StudentNumberService::class)->next());
    }

    public function test_without_a_school_year_the_calendar_year_is_used(): void
    {
        $this->travelTo('2030-06-15');

        $this->assertStringStartsWith('30-', app(StudentNumberService::class)->next());
    }

    public function test_taken_student_numbers_and_portal_usernames_are_never_issued(): void
    {
        Student::factory()->create(['student_no' => '26-1111-111']);
        $archived = Student::factory()->create(['student_no' => '26-2222-222']);
        $archived->delete();
        $account = Student::factory()->create();
        $account->forceFill(['portal_username' => '26-3333-333'])->save();

        $tries = ['1111-111', '2222-222', '3333-333', '3464-372'];
        $number = app(StudentNumberService::class)
            ->useRandom(function () use (&$tries) {
                return array_shift($tries);
            })
            ->next(2026);

        $this->assertSame('26-3464-372', $number);
    }
}
