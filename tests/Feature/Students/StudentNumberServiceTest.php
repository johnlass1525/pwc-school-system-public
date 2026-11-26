<?php

namespace Tests\Feature\Students;

use App\Modules\Students\Services\StudentNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_are_sequential_per_year_in_yyyy_nnnnn_format(): void
    {
        $service = app(StudentNumberService::class);

        $this->assertSame('2026-00001', $service->next(2026));
        $this->assertSame('2026-00002', $service->next(2026));
        $this->assertSame('2027-00001', $service->next(2027));
        $this->assertSame('2026-00003', $service->next(2026));
    }

    public function test_defaults_to_the_current_year(): void
    {
        $this->travelTo('2030-06-15');

        $this->assertSame('2030-00001', app(StudentNumberService::class)->next());
    }
}
