<?php

namespace Tests\Feature\Students;

use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use Livewire\Livewire;

/** Registration: typing the name lists students already in the system, so no one is registered twice. */
class ExistingStudentLookupTest extends StudentTestCase
{
    public function test_similar_names_match_the_start_of_the_last_and_first_name(): void
    {
        Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Juan']);
        Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Maria']);
        Student::factory()->create(['last_name' => 'Delos Santos', 'first_name' => 'Ana']);
        Student::factory()->create(['last_name' => 'Abad', 'first_name' => 'Juan']);
        $service = app(StudentService::class);

        $this->assertSame(['Juan', 'Maria', 'Ana'], $service->similarNames('del')->pluck('first_name')->all());
        $this->assertSame(['Maria'], $service->similarNames('dela cruz', 'ma')->pluck('first_name')->all());
        $this->assertCount(0, $service->similarNames('d'), 'One letter is too short to search.');
        $this->assertCount(0, $service->similarNames('Zamora'));
        $this->assertCount(0, $service->similarNames('%'));
    }

    public function test_registration_lists_existing_students_while_typing_the_name(): void
    {
        $existing = Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Juan']);
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(CreateStudent::class)
            ->assertDontSee('Already in the system')
            ->fillForm(['last_name' => 'Dela'])
            ->assertSee('Already in the system (1)')
            ->assertSee($existing->student_no)
            ->fillForm(['first_name' => 'Pedro'])
            ->assertDontSee('Already in the system');
    }

    public function test_edit_page_does_not_list_other_students(): void
    {
        $student = Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Juan']);
        Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Juana']);
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(EditStudent::class, ['record' => $student->getRouteKey()])
            ->assertDontSee('Already in the system');
    }
}
