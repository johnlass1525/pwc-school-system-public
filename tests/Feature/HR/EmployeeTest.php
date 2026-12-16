<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreatePersonnelProfile;
use App\Modules\HR\Filament\Resources\Employees\Pages\EditEmployee;
use App\Modules\HR\Filament\Resources\Employees\Pages\EditPersonnelProfile;
use App\Modules\HR\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\ContractsRelationManager;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDropdownOption;
use App\Modules\HR\Models\EmploymentContract;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeDropdownOptions;
use App\Modules\HR\Services\EmployeeService;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class EmployeeTest extends HrTestCase
{
    public function test_basic_personnel_profile_uses_the_existing_employee_record_and_contract_defaults(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $department = Department::query()->create(['code' => 'BASIC', 'name' => 'Basic Profile Department']);
        $position = Position::query()->create(['title' => 'Basic Profile Position']);
        $college = EmployeeDropdownOptions::create('college', 'College');
        $this->get(EmployeeResource::getUrl('profile'))->assertOk()->assertSee('New Personnel Profile')
            ->assertSee('End of contract')->assertSee('Profile photo')->assertDontSee('Government IDs and bank')
            ->assertDontSee('Login account');

        $form = Livewire::test(CreatePersonnelProfile::class)->fillForm([
            'first_name' => 'Sam',
            'middle_name' => 'Lee',
            'last_name' => 'Flores',
            'sex' => 'female',
            'birthdate' => '1991-06-15',
            'date_hired' => '2018-06-01',
            'planned_contract_end' => '2018-05-31',
            'contact_no' => '09123456789',
            'address' => 'Davao City',
            'position_id' => $position->id,
            'employment_status' => EmploymentStatus::Regular->value,
            'college' => $college,
            'department_id' => $department->id,
        ])->call('create')->assertHasFormErrors(['planned_contract_end']);

        $form->fillForm(['planned_contract_end' => '2019-05-31'])->call('create')->assertHasNoFormErrors();
        $employee = Employee::query()->where('employee_no', '18-150691')->sole();
        $form->assertRedirect(EmployeeResource::getUrl('view', ['record' => $employee]));
        $this->assertSame('Sam', $employee->first_name);
        $this->assertSame('Lee', $employee->middle_name);
        $this->assertSame('09123456789', $employee->contact_no);
        $this->assertSame('Davao City', $employee->address);
        $this->assertSame($position->id, $employee->position_id);
        $this->assertSame($department->id, $employee->department_id);
        $this->assertSame('College', $employee->college);
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertSame('2019-05-31', $employee->planned_contract_end->toDateString());
        $this->assertNull($employee->user_id);
        $this->assertFalse($employee->contracts()->exists());

        Livewire::test(ContractsRelationManager::class, [
            'ownerRecord' => $employee,
            'pageClass' => ViewEmployee::class,
        ])->mountAction(TestAction::make('newContract')->table())
            ->assertSchemaStateSet(['ends_on' => '2019-05-31']);

        Livewire::test(EditPersonnelProfile::class, ['record' => $employee->getRouteKey()])
            ->assertFormSet(['planned_contract_end' => '2019-05-31'])
            ->fillForm(['planned_contract_end' => '2019-06-30'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('2019-06-30', $employee->fresh()->planned_contract_end->toDateString());
    }

    public function test_read_only_hr_cannot_create_a_personnel_profile(): void
    {
        $employee = $this->hire();
        $this->actingAs($this->userWithRole('school_head'));
        $this->get(EmployeeResource::getUrl('profile'))->assertForbidden();
        $this->get(EmployeeResource::getUrl('profile-edit', ['record' => $employee]))->assertForbidden();
    }

    public function test_personnel_profile_loads_the_saved_photo_from_the_current_origin(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));
        $disk = Storage::fake('public', ['url' => 'http://storage-host.test:8000/storage']);
        $photoPath = $disk->putFileAs('employee-photos', UploadedFile::fake()->image('portrait.jpg'), 'portrait.jpg');
        $employee = $this->hire(['photo_path' => $photoPath]);

        $profile = Livewire::test(EditPersonnelProfile::class, ['record' => $employee->getRouteKey()]);
        $upload = $profile->instance()->getSchema('form')->getFlatFields()['photo_path'];

        $this->assertSame(url('storage/'.$photoPath), array_values($upload->getUploadedFiles())[0]['url']);
    }

    public function test_profile_search_opens_the_selected_employees_basic_editor(): void
    {
        $this->travelTo('2026-12-04');
        $this->actingAs($this->userWithRole('super_admin'));
        $employee = $this->hire(['employee_no' => 'PROFILE-001', 'email' => 'retained@example.test']);
        $other = $this->hire(['employee_no' => 'PROFILE-002', 'first_name' => 'Mina', 'last_name' => 'Reyes']);
        $archived = $this->hire(['employee_no' => 'PROFILE-003']);
        $archived->delete();
        $editUrl = EmployeeResource::getUrl('profile-edit', ['record' => $employee]);

        $this->get(EmployeeResource::getUrl('profile'))->assertOk()
            ->assertSeeInOrder(['Search employee', 'Personal information']);

        $create = Livewire::test(CreatePersonnelProfile::class);
        $lookup = $create->instance()->form->getComponent('employee_search');
        $label = "{$employee->employee_no} – {$employee->full_name}";
        $this->assertSame([$employee->id => $label], $lookup->getSearchResults('Santos, Ana'));
        $this->assertSame([$employee->id => $label], $lookup->getSearchResults('PROFILE-001'));
        $this->assertSame([], $lookup->getSearchResults('PROFILE-003'));
        $create->set('data.employee_search', $employee->getKey())->assertRedirect($editUrl);

        $this->get($editUrl)->assertOk()->assertSee('Edit Personnel Profile')
            ->assertSeeInOrder(['Search employee', 'Personal information'])
            ->assertDontSee('Government IDs and bank')
            ->assertDontSee('Leave credit adjustments');
        $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))
            ->assertOk()->assertSeeHtml('id="employee-contracts"');

        $editor = Livewire::test(EditPersonnelProfile::class, ['record' => $employee->getRouteKey()])
            ->assertFormSet(['employee_no' => 'PROFILE-001', 'current_contract_end' => null])
            ->assertFormFieldIsHidden('planned_contract_end')
            ->fillForm(['contact_no' => '09123456789', 'current_contract_end' => '2027-05-31']);
        $this->assertSame([], $editor->instance()->getRelationManagers());
        $this->assertArrayNotHasKey('email', $editor->instance()->data);
        $editor->call('save')->assertHasNoFormErrors()->assertRedirect($editUrl);

        $this->assertSame('09123456789', $employee->fresh()->contact_no);
        $this->assertSame('retained@example.test', $employee->fresh()->email);
        $this->assertSame('2027-05-31', $employee->fresh()->currentContract->ends_on->toDateString());
        $this->assertNull($other->fresh()->contact_no);
        $this->assertDatabaseCount('employees', 3);

        Livewire::test(EditPersonnelProfile::class, ['record' => $employee->getRouteKey()])
            ->set('data.employee_search', $other->getKey())
            ->assertRedirect(EmployeeResource::getUrl('profile-edit', ['record' => $other]));
    }

    public function test_hiring_uses_the_school_year_and_birthdate_for_the_id_and_creates_the_first_contract(): void
    {
        SchoolYear::query()->create(['name' => '2018-2019', 'starts_on' => '2018-06-01', 'ends_on' => '2019-04-30']);
        $a = $this->hire(['date_hired' => '2018-06-01', 'birthdate' => '1991-06-15']);
        $b = $this->hire(['date_hired' => '2019-01-05', 'birthdate' => '1990-01-09', 'first_name' => 'Ben']);
        $c = $this->hire(['date_hired' => '2026-01-05', 'birthdate' => '1994-02-05', 'first_name' => 'Cy']);

        $this->assertSame(['18-150691', '18-090190', '26-050294'], [$a->employee_no, $b->employee_no, $c->employee_no]);

        $contract = $a->contracts()->sole();
        $this->assertSame('2018-06-01', $contract->starts_on->toDateString());
        $this->assertSame('25000.00', $contract->rate);
        $this->assertTrue($a->fresh()->currentContract->is($contract));
    }

    public function test_new_contract_closes_the_previous_one_and_updates_the_employee(): void
    {
        $employee = $this->hire([], ['employment_status' => EmploymentStatus::Probationary, 'rate' => 20000]);
        $senior = Position::query()->create(['title' => 'Teacher II']);

        app(EmployeeService::class)->addContract($employee, [
            'position_id' => $senior->id, 'employment_status' => EmploymentStatus::Regular,
            'starts_on' => '2025-06-01', 'pay_basis' => PayBasis::Monthly, 'rate' => 27000, 'notes' => 'Regularization',
        ]);

        $contracts = $employee->contracts()->orderBy('starts_on')->get();
        $this->assertSame('2025-05-31', $contracts[0]->ends_on->toDateString());
        $this->assertNull($contracts[1]->ends_on);

        $employee->refresh();
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertTrue($employee->position->is($senior));
        $this->assertSame('27000.00', $employee->currentContract->rate);
    }

    public function test_contract_dates_can_be_corrected(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['date_hired' => '2018-06-15'], ['starts_on' => '2026-11-27', 'rate' => 21000]);
        $first = $employee->contracts()->sole();
        $second = app(EmployeeService::class)->addContract($employee, [
            'employment_status' => EmploymentStatus::Regular, 'starts_on' => '2026-12-15', 'pay_basis' => PayBasis::Monthly, 'rate' => 23000,
        ]);
        $correct = fn (EmploymentContract $contract, array $data) => Livewire::test(ContractsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => ViewEmployee::class])
            ->callTableAction('edit', $contract, $data);

        // The start date can be moved back to cover earlier months (not before the hire date).
        $correct($first, ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-14', 'notes' => 'Start date corrected'])->assertHasNoTableActionErrors()->assertNotNotified('Contract not corrected');
        $this->assertSame(['2026-01-01', '2026-12-14', 'Start date corrected', '21000.00'],
            [$first->fresh()->starts_on->toDateString(), $first->fresh()->ends_on->toDateString(), $first->fresh()->notes, $first->fresh()->rate]);
        $correct($first, ['starts_on' => '2018-06-14'])->assertNotified('Contract not corrected');
        $this->assertSame('2026-01-01', $first->fresh()->starts_on->toDateString());

        // It stays between the contracts before and after it; an earlier one that would overlap ends the day before.
        $correct($second, ['starts_on' => '2026-01-01'])->assertNotified('Contract not corrected');
        $correct($first, ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-15'])->assertNotified('Contract not corrected');
        $correct($second, ['starts_on' => '2026-12-01', 'ends_on' => null])->assertNotNotified('Contract not corrected');
        $this->assertSame(['2026-11-30', '2026-12-01'], [$first->fresh()->ends_on->toDateString(), $second->fresh()->starts_on->toDateString()]);
        $this->assertNull($second->fresh()->ends_on);

        // Left open while a later contract exists, it ends the day before that one.
        $correct($first, ['starts_on' => '2026-02-01', 'ends_on' => null])->assertNotNotified('Contract not corrected');
        $this->assertSame(['2026-02-01', '2026-11-30'], [$first->fresh()->starts_on->toDateString(), $first->fresh()->ends_on->toDateString()]);
    }

    public function test_contract_cannot_start_before_an_existing_one(): void
    {
        $employee = $this->hire();

        $this->expectException(ValidationException::class);
        app(EmployeeService::class)->addContract($employee, [
            'employment_status' => EmploymentStatus::Regular, 'starts_on' => '2024-01-01', 'pay_basis' => PayBasis::Monthly, 'rate' => 1,
        ]);
    }

    public function test_separation_closes_the_contract_and_cancels_later_pending_leave(): void
    {
        $this->travelTo('2026-03-02');
        $employee = $this->hire();
        $leave = app(LeaveService::class)->file($employee, $this->leaveType('VL'), '2026-03-20', '2026-03-20');

        app(EmployeeService::class)->separate($employee, EmploymentStatus::Resigned, '2026-03-13', 'Moved abroad');

        $employee->refresh();
        $this->assertSame(EmploymentStatus::Resigned, $employee->employment_status);
        $this->assertSame('2026-03-13', $employee->date_separated->toDateString());
        $this->assertSame('2026-03-13', $employee->contracts()->sole()->ends_on->toDateString());
        $this->assertSame(LeaveStatus::Cancelled, $leave->fresh()->status);
        $this->assertFalse(Employee::query()->active()->whereKey($employee->id)->exists());
    }

    public function test_government_ids_are_encrypted_at_rest_and_kept_out_of_the_audit_log(): void
    {
        $employee = $this->hire(['tin' => '123-456-789-000', 'sss_no' => '34-1234567-8']);
        $employee->update(['tin' => '999-888-777-000', 'contact_no' => '09170000000']);

        $raw = DB::table('employees')->where('id', $employee->id)->first();
        $this->assertNotSame('999-888-777-000', $raw->tin);
        $this->assertStringNotContainsString('34-1234567-8', $raw->sss_no);
        $this->assertSame('999-888-777-000', $employee->fresh()->tin);

        $audits = Audit::query()->where('auditable_type', Employee::class)->get();
        $this->assertNotEmpty($audits);
        foreach ($audits as $audit) {
            $this->assertArrayNotHasKey('tin', $audit->new_values);
            $this->assertArrayNotHasKey('sss_no', $audit->new_values);
        }
    }

    public function test_hr_creates_personal_data_and_adds_the_first_contract_separately(): void
    {
        $this->travelTo('2026-12-02');
        $this->actingAs($this->userWithRole('hr_officer'));
        $position = Position::query()->create(['title' => 'Cashier']);

        $this->assertSame('Personal Data', EmployeeResource::getNavigationLabel());
        $this->get(EmployeeResource::getUrl('index'))->assertOk()->assertSee('Personal Data');

        Livewire::test(CreateEmployee::class)
            ->assertDontSee('First contract')
            ->fillForm([
                'last_name' => 'Reyes', 'first_name' => 'Joy', 'sex' => 'female', 'date_hired' => '2026-11-02',
                'birthdate' => '1991-06-15',
                'tin' => '111-222-333-000',
                'position_id' => $position->id, 'employment_status' => 'probationary',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->sole();
        $this->assertSame('26-150691', $employee->employee_no);
        $this->assertSame('111-222-333-000', $employee->tin);
        $this->assertSame(EmploymentStatus::Probationary, $employee->employment_status);
        $this->assertSame($position->id, $employee->position_id);
        $this->assertFalse($employee->contracts()->exists());

        Livewire::test(ContractsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => ViewEmployee::class])
            ->callTableAction('newContract', data: ['employment_status' => 'regular', 'rate' => 18500, 'ends_on' => '2027-05-31'])
            ->assertHasNoTableActionErrors();

        $contract = $employee->fresh()->currentContract;
        $this->assertSame('2026-11-02', $contract->starts_on->toDateString());
        $this->assertSame('2027-05-31', $contract->ends_on->toDateString());
        $this->assertSame('18500.00', $contract->rate);
    }

    public function test_hr_can_search_by_name_or_id_and_switch_to_the_selected_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['employee_no' => 'HR-100']);
        $other = $this->hire(['employee_no' => 'HR-200', 'first_name' => 'Mina', 'last_name' => 'Reyes']);
        $archived = $this->hire(['employee_no' => 'HR-101']);
        $archived->delete();

        $create = Livewire::test(CreateEmployee::class)->assertSee('Search employee');
        $lookup = $create->instance()->form->getComponent('employee_search');
        $expected = [$employee->id => "{$employee->employee_no} – {$employee->full_name}"];
        $this->assertSame($expected, $lookup->getSearchResults('Ana Santos'));
        $this->assertSame($expected, $lookup->getSearchResults('Santos, Ana'));
        $this->assertSame($expected, $lookup->getSearchResults('HR-10'));

        $create->set('data.employee_search', $employee->getKey())
            ->assertRedirect(EmployeeResource::getUrl('edit', ['record' => $employee]));

        Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->set('data.employee_search', $other->getKey())
            ->assertRedirect(EmployeeResource::getUrl('edit', ['record' => $other]));

        $this->actingAs($this->userWithRole('school_head'));
        $this->get(EmployeeResource::getUrl('edit', ['record' => $employee]))->assertForbidden();
    }

    public function test_hr_can_enter_an_id_when_generation_is_blocked(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $archived = $this->hire(['date_hired' => '2026-11-02', 'birthdate' => '1991-06-15']);
        $archived->delete();

        $form = Livewire::test(CreateEmployee::class)
            ->fillForm([
                'last_name' => 'Reyes', 'first_name' => 'Joy', 'sex' => 'female', 'date_hired' => '2026-11-02',
            ])
            ->call('create')
            ->assertHasFormErrors(['birthdate' => 'required'])
            ->fillForm(['birthdate' => '1991-06-15'])
            ->call('create')
            ->assertHasFormErrors(['employee_no']);

        $this->assertSame(0, Employee::query()->count());

        $form->fillForm(['employee_no' => '  HR-150691  ', 'birthdate' => null])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('HR-150691', Employee::query()->sole()->employee_no);
    }

    public function test_hr_can_edit_a_legacy_id_and_cannot_use_another_employees_id(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['employee_no' => 'EMP-2024-0001', 'birthdate' => null]);
        $other = $this->hire(['employee_no' => 'HR-002']);

        Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->fillForm(['employee_no' => $other->employee_no])
            ->call('save')
            ->assertHasFormErrors(['employee_no' => 'unique'])
            ->fillForm(['employee_no' => '24-150691'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('24-150691', $employee->fresh()->employee_no);
    }

    public function test_hr_can_edit_position_tenure_and_end_date_on_the_current_contract(): void
    {
        $this->travelTo('2026-12-02');
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire([], ['employment_status' => EmploymentStatus::Probationary]);
        $originalPositionId = $employee->position_id;
        $current = $employee->currentContract;
        $position = Position::query()->create(['title' => 'Teacher II']);
        $next = app(EmployeeService::class)->addContract($employee, [
            'position_id' => $originalPositionId, 'employment_status' => EmploymentStatus::Contractual,
            'starts_on' => '2027-01-01', 'pay_basis' => PayBasis::Monthly, 'rate' => 27000,
        ]);

        $form = Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->fillForm(['position_id' => $position->id, 'employment_status' => 'regular', 'current_contract_end' => '2027-01-01'])
            ->call('save')
            ->assertHasFormErrors(['current_contract_end']);

        $this->assertSame($originalPositionId, $employee->fresh()->position_id);
        $this->assertSame('2026-12-31', $current->fresh()->ends_on->toDateString());

        $form->fillForm(['current_contract_end' => '2026-12-15'])
            ->assertFormSet(['current_contract_end' => '2026-12-15'])
            ->call('save')
            ->assertRedirect(EmployeeResource::getUrl('view', ['record' => $employee]));

        $employee->refresh();
        $current->refresh();
        $this->assertSame($position->id, $employee->position_id);
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertSame($position->id, $current->position_id);
        $this->assertSame(EmploymentStatus::Regular, $current->employment_status);
        $this->assertSame('2026-12-15', $current->ends_on->toDateString());
        $this->assertSame('25000.00', $current->rate);
        $this->assertSame($originalPositionId, $next->fresh()->position_id);
        $this->assertSame(EmploymentStatus::Contractual, $next->fresh()->employment_status);
        $this->assertSame(2, $employee->contracts()->count());
    }

    public function test_hr_saves_and_updates_personal_data_with_a_profile_photo(): void
    {
        $this->travelTo('2026-12-01');
        Storage::fake('public');
        $this->actingAs($this->userWithRole('hr_officer'));
        $position = Position::query()->create(['title' => 'Instructor']);
        foreach (['employment_category' => 'Academic Personnel', 'college' => 'College of Technology', 'team' => 'Systems', 'nationality' => 'Filipino', 'religion' => 'Buddhist'] as $field => $name) {
            EmployeeDropdownOptions::create($field, $name);
        }

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'first_name' => 'Alex', 'last_name' => 'Torres', 'salutation' => 'Dr.', 'sex' => 'female',
                'birthdate' => '1991-06-15', 'date_hired' => '2024-09-01', 'civil_status' => 'married',
                'employment_category' => 'Academic Personnel', 'employment_type' => 'full_time',
                'college' => 'College of Technology', 'team' => 'Systems',
                'place_of_birth' => 'Northville', 'nationality' => 'Filipino', 'religion' => 'Buddhist',
                'father_name' => 'Marco Torres', 'father_occupation' => 'Driver', 'father_is_living' => '0',
                'mother_name' => 'Eva Torres', 'mother_occupation' => 'Teacher', 'mother_is_living' => '1',
                'height_cm' => '166.50', 'weight_lbs' => '129.25', 'blood_type' => 'AB-',
                'distinguishing_marks' => 'Small birthmark', 'remarks' => 'Prefers email contact.',
                'peraa_no' => 'PERAA-TEST-007',
                'position_id' => $position->id, 'employment_status' => 'regular',
            ])
            ->set('data.photo_path', [UploadedFile::fake()->image('profile.png', 100, 100)])
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->sole();
        $this->assertSame('24-150691', $employee->employee_no);
        $this->assertSame(35, $employee->age);
        $this->assertSame('2 years and 3 months', $employee->length_of_service);
        $this->assertFalse($employee->father_is_living);
        $this->assertTrue($employee->mother_is_living);
        $this->assertSame('166.50', $employee->height_cm);
        $this->assertSame('129.25', $employee->weight_lbs);
        $this->assertNull($employee->currentContract);
        $this->assertNotNull($employee->photo_path);
        $this->assertStringStartsWith('employee-photos/', $employee->photo_path);
        Storage::disk('public')->assertExists($employee->photo_path);

        $newPosition = Position::query()->create(['title' => 'Senior Instructor']);
        EmployeeDropdownOptions::create('team', 'Learning Technology');
        Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->assertFormSet(['father_is_living' => false, 'mother_is_living' => true])
            ->fillForm([
                'team' => 'Learning Technology', 'remarks' => 'Updated contact preference.',
                'position_id' => $newPosition->id, 'employment_status' => 'part_time',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $updated = $employee->fresh();
        $this->assertSame('Learning Technology', $updated->team);
        $this->assertSame($newPosition->id, $updated->position_id);
        $this->assertSame(EmploymentStatus::PartTime, $updated->employment_status);
        $this->assertFalse($updated->contracts()->exists());
        $this->assertFalse($updated->father_is_living);
        $this->assertSame($employee->photo_path, $updated->photo_path);
        Storage::disk('public')->assertExists($updated->photo_path);
        $this->assertSame('PERAA-TEST-007', $updated->peraa_no);
        $this->assertNotSame($updated->peraa_no, DB::table('employees')->where('id', $updated->id)->value('peraa_no'));

        $url = EmployeeResource::getUrl('view', ['record' => $employee]);
        $this->get($url.'?tab=personal-details::data::tab')->assertOk()
            ->assertSee('Northville')->assertSee('Deceased')->assertSee('Updated contact preference.');
        $this->get($url.'?tab=job::data::tab')->assertOk()
            ->assertSee('Learning Technology')->assertSee('Full-time')->assertSee('Senior Instructor');
        $this->get($url.'?tab=government-ids::data::tab')->assertOk()->assertSee('PERAA-TEST-007');

        $this->actingAs($this->userWithRole('school_head'));
        $this->get($url)->assertOk()->assertSee($employee->employee_no)
            ->assertDontSee('Northville')->assertDontSee('PERAA-TEST-007')->assertDontSee('Updated contact preference.');

        foreach (Audit::query()->where('auditable_type', Employee::class)->get() as $audit) {
            $this->assertArrayNotHasKey('peraa_no', $audit->new_values);
            $this->assertArrayNotHasKey('remarks', $audit->new_values);
        }
    }

    public function test_hr_adds_and_selects_dropdown_names_from_the_personal_data_form(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));

        $form = Livewire::test(CreateEmployee::class)->assertSee('Update')->fillForm([
            'employee_no' => 'HR-001', 'first_name' => 'Alex', 'last_name' => 'Torres', 'sex' => 'female',
        ]);

        $form->callAction(TestAction::make('createOption')->schemaComponent('department_id'), data: [
            'code' => 'STR', 'name' => 'Student Transition',
        ])->assertHasNoActionErrors();
        $department = Department::query()->where('code', 'STR')->sole();

        $form->callAction(TestAction::make('createOption')->schemaComponent('position_id'), data: [
            'title' => 'Campus Coordinator', 'department_id' => $department->id,
        ])->assertHasNoActionErrors();
        $position = Position::query()->where('title', 'Campus Coordinator')->sole();

        $form->callAction(TestAction::make('createOption')->schemaComponent('team'), data: ['name' => 'Student Services'])
            ->assertHasNoActionErrors();

        $form->callAction(TestAction::make('createOption')->schemaComponent('employment_status'), data: [
            'name' => 'Tenured staff', 'value' => 'regular',
        ])->assertHasNoActionErrors();
        $selection = EmployeeDropdownOption::query()->where('name', 'Tenured staff')->sole();

        $form->assertFormSet([
            'department_id' => $department->id, 'position_id' => $position->id,
            'team' => 'Student Services', 'employment_status' => 'option:'.$selection->id,
        ])->call('create')->assertHasNoFormErrors();

        $employee = Employee::query()->sole();
        $this->assertSame($department->id, $employee->department_id);
        $this->assertSame($position->id, $employee->position_id);
        $this->assertSame('Student Services', $employee->team);
        $this->assertSame(EmploymentStatus::Regular, $employee->employment_status);
        $this->assertSame('Tenured staff', $employee->dropdownSelection('employment_status')['name']);

        $edit = Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->assertFormSet(['employment_status' => 'option:'.$selection->id]);
        $edit->callAction(TestAction::make('createOption')->schemaComponent('position_id'), data: [
            'title' => 'Senior Campus Coordinator', 'department_id' => $department->id,
        ])->assertHasNoActionErrors()->call('save')->assertHasNoFormErrors();

        $this->assertSame('Senior Campus Coordinator', $employee->fresh()->position->title);
        $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))->assertOk()->assertSee('Tenured staff');
    }

    public function test_only_hr_sees_government_ids_and_pay(): void
    {
        $employee = $this->hire(['tin' => '123-456-789-000']);
        $url = EmployeeResource::getUrl('view', ['record' => $employee]);

        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get($url.'?tab=government-ids::data::tab')->assertOk()->assertSee('123-456-789-000');

        $this->actingAs($this->userWithRole('school_head'));
        $this->get($url)->assertOk()->assertSee($employee->employee_no)->assertDontSee('123-456-789-000')->assertDontSee('25,000');

        $this->actingAs($this->userWithRole('teacher'));
        $this->get($url)->assertForbidden();
    }
}
