<?php

namespace Tests\Feature\Students;

use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Filament\Resources\Students\Pages\ViewStudent;
use App\Modules\Students\Filament\Resources\Students\RelationManagers\GuardiansRelationManager;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class StudentRegistrationTest extends StudentTestCase
{
    public function test_registrar_registers_a_student_with_guardians_from_the_form(): void
    {
        $this->travelTo('2026-06-01');
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(CreateStudent::class)
            ->fillForm([
                'last_name' => 'Dela Cruz',
                'first_name' => 'Juan',
                'middle_name' => 'Santos',
                'sex' => 'male',
                'birthdate' => '2015-03-10',
                'lrn' => '123456789012',
                'guardians' => [
                    ['last_name' => 'Dela Cruz', 'first_name' => 'Maria', 'relationship' => 'mother', 'contact_no' => '09171234567', 'is_primary' => true],
                    ['last_name' => 'Dela Cruz', 'first_name' => 'Jose', 'relationship' => 'father', 'is_primary' => false],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $student = Student::query()->sole();
        $this->assertMatchesRegularExpression('/^26\d{6}$/', $student->student_no); // temporary ID until enrolled
        $this->assertTrue($student->is_temporary);
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertSame('Dela Cruz, Juan S.', $student->full_name);
        $this->assertTrue($student->portal_requires_setup);
        $this->assertSame($student->student_no, $student->portalLoginId());
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $student->portal_setup_code_hash);
        $this->assertCount(2, $student->guardians);

        $primary = $student->guardians->firstWhere('pivot.is_primary', true);
        $this->assertSame('Maria', $primary->first_name);
        $this->assertSame(GuardianRelationship::Mother, $primary->pivot->relationship);
    }

    public function test_form_validates_required_fields_and_lrn_format(): void
    {
        $this->actingAs($this->userWithRole('registrar'));

        Livewire::test(CreateStudent::class)
            ->fillForm(['last_name' => '', 'first_name' => '', 'lrn' => '12345'])
            ->call('create')
            ->assertHasFormErrors(['last_name' => 'required', 'first_name' => 'required', 'sex' => 'required', 'lrn']);

        $this->assertDatabaseCount('students', 0);
    }

    public function test_status_change_is_written_to_the_audit_log(): void
    {
        $user = $this->userWithRole('registrar');
        $this->actingAs($user);
        $student = app(StudentService::class)->register(['last_name' => 'Reyes', 'first_name' => 'Ana', 'sex' => 'female']);

        Livewire::test(EditStudent::class, ['record' => $student->getRouteKey()])
            ->fillForm(['status' => 'dropped'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(StudentStatus::Dropped, $student->fresh()->status);

        $audit = Audit::query()->where('auditable_id', $student->id)->where('event', 'updated')->sole();
        $this->assertSame(['status' => 'active'], $audit->old_values);
        $this->assertSame(['status' => 'dropped'], $audit->new_values);
        $this->assertSame($user->id, (int) $audit->user_id);
    }

    public function test_deleting_a_student_is_a_soft_delete(): void
    {
        $student = Student::factory()->create();

        $student->delete();

        $this->assertSoftDeleted($student);
    }

    public function test_only_one_primary_guardian_per_student(): void
    {
        $service = app(StudentService::class);
        $student = $service->register(['last_name' => 'Cruz', 'first_name' => 'Ben', 'sex' => 'male'], [
            ['last_name' => 'Cruz', 'first_name' => 'Liza', 'relationship' => 'mother', 'is_primary' => true],
        ]);

        $father = $service->addGuardian($student, [
            'last_name' => 'Cruz', 'first_name' => 'Ramon', 'relationship' => 'father', 'is_primary' => true,
        ]);

        $primaries = $student->guardians()->wherePivot('is_primary', true)->get();
        $this->assertCount(1, $primaries);
        $this->assertTrue($primaries->first()->is($father));
    }

    public function test_siblings_can_share_an_existing_guardian(): void
    {
        $service = app(StudentService::class);
        $mother = Guardian::factory()->create();
        $a = $service->register(['last_name' => 'Lim', 'first_name' => 'Kai', 'sex' => 'male']);
        $b = $service->register(['last_name' => 'Lim', 'first_name' => 'Mia', 'sex' => 'female']);

        $service->addGuardian($a, ['guardian_id' => $mother->id, 'relationship' => 'mother']);
        $service->addGuardian($b, ['guardian_id' => $mother->id, 'relationship' => 'mother']);

        $this->assertCount(2, $mother->students);
        $this->assertDatabaseCount('guardians', 1);
    }

    public function test_linking_an_existing_guardian_as_primary_from_the_profile(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $service = app(StudentService::class);
        $student = $service->register(['last_name' => 'Tan', 'first_name' => 'Leo', 'sex' => 'male'], [
            ['last_name' => 'Tan', 'first_name' => 'Grace', 'relationship' => 'mother', 'is_primary' => true],
        ]);
        $uncle = Guardian::factory()->create(['first_name' => 'Victor']);

        Livewire::test(GuardiansRelationManager::class, ['ownerRecord' => $student, 'pageClass' => ViewStudent::class])
            ->callTableAction('attach', data: ['recordId' => $uncle->id, 'relationship' => 'guardian', 'is_primary' => true])
            ->assertHasNoTableActionErrors();

        $primaries = $student->guardians()->wherePivot('is_primary', true)->get();
        $this->assertCount(1, $primaries);
        $this->assertTrue($primaries->first()->is($uncle));
        $this->assertCount(2, $student->guardians()->get());
    }

    public function test_list_can_search_by_name_and_filter_by_status(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $juan = Student::factory()->create(['last_name' => 'Dela Cruz', 'first_name' => 'Juan']);
        $ana = Student::factory()->create(['last_name' => 'Reyes', 'first_name' => 'Ana']);
        $grad = Student::factory()->create(['last_name' => 'Santos', 'status' => StudentStatus::Graduated]);

        Livewire::test(ListStudents::class)
            ->searchTable('Juan')
            ->assertCanSeeTableRecords([$juan])
            ->assertCanNotSeeTableRecords([$ana, $grad]);

        Livewire::test(ListStudents::class)
            ->filterTable('status', ['graduated'])
            ->assertCanSeeTableRecords([$grad])
            ->assertCanNotSeeTableRecords([$juan, $ana]);
    }
}
