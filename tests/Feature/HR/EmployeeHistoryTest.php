<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Filament\Pages\PreviousEmploymentRecord;
use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\EducationRecordsRelationManager;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\PreviousEmploymentsRelationManager;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\ServiceRecordsRelationManager;
use App\Modules\HR\Models\EmployeePreviousEmployment;
use Livewire\Livewire;

class EmployeeHistoryTest extends HrTestCase
{
    public function test_previous_employment_can_be_saved_viewed_and_changed_for_the_selected_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $other = $this->hire(['last_name' => 'Rivera']);
        $other->previousEmployments()->create(['company_name' => 'Other employer', 'position' => 'Assistant']);

        $this->get(PreviousEmploymentRecord::getUrl())->assertOk()->assertSee('Search employee');
        $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))->assertOk()->assertSee('Employee history')
            ->assertSee(PreviousEmploymentRecord::getUrl(['employee' => $employee->id]));

        $manager = Livewire::test(PreviousEmploymentsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => PreviousEmploymentRecord::class]);
        $manager->callTableAction('create', data: [
            'company_name' => 'Example Research Center', 'position' => 'Records Assistant',
            'started_on' => '2019-06-01', 'ended_on' => '2019-05-31',
        ])->assertHasTableActionErrors(['ended_on' => 'after_or_equal']);

        $manager->setTableActionData([
            'company_name' => 'Example Research Center', 'address' => '21 Sample Street', 'phone_number' => '5550100',
            'position' => 'Records Assistant', 'office_department' => 'Records Office', 'is_administrative' => true,
            'employment_status' => 'Full-time', 'salary' => '18000.50', 'started_on' => '2019-06-01', 'ended_on' => '2023-03-31',
            'probationary_period' => 'June to November 2019', 'regular_period' => 'December 2019 to March 2023',
            'responsibilities' => 'Maintained archives', 'achievements' => 'Service award', 'reason_for_leaving' => 'Relocation',
        ])->callMountedTableAction()->assertHasNoTableActionErrors();

        $job = $employee->previousEmployments()->sole();
        $this->assertSame('18000.50', $job->salary);
        $this->assertTrue($job->is_administrative);
        $this->assertSame('Maintained archives', $job->responsibilities);

        $page = Livewire::withQueryParams(['employee' => $employee->id])->test(PreviousEmploymentRecord::class)
            ->assertSee($employee->full_name)->assertSee('Example Research Center')->assertDontSee('Other employer');
        $page->set('employeeId', $other->id)->assertSee($other->full_name)->assertSee('Other employer')
            ->assertDontSee('Example Research Center');

        $manager->mountTableAction('view', $job)->assertTableActionDataSet(['reason_for_leaving' => 'Relocation']);
        $manager->unmountTableAction()->callTableAction('edit', $job, data: ['achievements' => 'Outstanding service award'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Outstanding service award', $job->fresh()->achievements);

        $manager->callTableAction('delete', $job)->assertHasNoTableActionErrors();
        $this->assertSoftDeleted($job);
        $this->assertDatabaseHas('audits', ['auditable_type' => EmployeePreviousEmployment::class, 'auditable_id' => $job->id, 'event' => 'updated']);
    }

    public function test_school_service_and_education_have_separate_records_for_the_employee(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $params = ['ownerRecord' => $employee, 'pageClass' => ServiceRecordAndEducation::class];

        Livewire::test(ServiceRecordsRelationManager::class, $params)->callTableAction('create', data: [
            'position' => 'Library coordinator', 'office_department' => 'Library', 'started_on' => '2024-08-01',
            'employment_status' => 'Regular', 'responsibilities' => 'Coordinated cataloging',
        ])->assertHasNoTableActionErrors();

        Livewire::test(EducationRecordsRelationManager::class, $params)->callTableAction('create', data: [
            'school_name' => 'Example State University', 'education_level' => 'College',
            'degree_program' => 'BS Information Systems', 'year_graduated' => 2018, 'honors_awards' => 'Cum laude',
        ])->assertHasNoTableActionErrors();

        $this->assertSame('Library coordinator', $employee->serviceRecords()->sole()->position);
        $this->assertSame(2018, $employee->educationRecords()->sole()->year_graduated);
        $this->assertSame(1, $employee->contracts()->count());
        $this->get(ServiceRecordAndEducation::getUrl(['employee' => $employee->id]))->assertOk()
            ->assertSee('Library coordinator')->assertSee('Example State University')->assertSee('School contract history')->assertSee('Teacher I');
    }

    public function test_history_requires_personal_data_access_and_hr_management(): void
    {
        $employee = $this->hire();
        $urls = [PreviousEmploymentRecord::getUrl(['employee' => $employee->id]), ServiceRecordAndEducation::getUrl(['employee' => $employee->id])];

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }

        $this->actingAs($this->userWithRole('school_head'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        Livewire::test(PreviousEmploymentsRelationManager::class, ['ownerRecord' => $employee, 'pageClass' => PreviousEmploymentRecord::class])
            ->assertForbidden();

        $staff = User::factory()->create();
        $staff->givePermissionTo(['hr.view', 'hr.manage']);
        $this->actingAs($staff)->get($urls[1])->assertForbidden();
    }
}
