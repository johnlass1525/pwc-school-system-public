<?php

namespace Tests\Feature\HR;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\EditEmployee;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeDropdownOptions;
use App\Modules\HR\Services\EmployeeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

class EmployeeDocumentTest extends HrTestCase
{
    public function test_hr_can_open_and_print_a_private_201_file_with_the_uploaded_photo(): void
    {
        $this->travelTo('2026-12-02');
        config(['school.logo_path' => public_path('images/no-test-logo.png')]);
        Storage::fake('public');
        Storage::disk('public')->putFileAs('employee-photos', UploadedFile::fake()->image('portrait.jpg', 180, 220), 'portrait.jpg');
        $department = Department::query()->create(['code' => 'FAC', 'name' => 'Faculty Services']);
        $position = Position::query()->create(['title' => 'Senior Campus Coordinator', 'department_id' => $department->id]);
        $tenure = EmployeeDropdownOptions::create('employment_status', 'Tenured staff', 'regular');
        $employee = $this->hire([
            'employee_no' => 'HR-201', 'salutation' => 'Dr.', 'middle_name' => 'Reyes',
            'birthdate' => '1990-01-15', 'place_of_birth' => 'Sample City', 'nationality' => 'Filipino',
            'civil_status' => 'married', 'religion' => 'Roman Catholic',
            'photo_path' => 'employee-photos/portrait.jpg', 'department_id' => $department->id,
            'contact_no' => '09170001234', 'email' => 'ana.santos@example.test',
            'address' => "75 Sample Avenue\nSample City", 'emergency_contact_name' => 'Ramon Santos',
            'emergency_contact_no' => '09170005678', 'employment_category' => 'Academic Personnel',
            'employment_type' => 'full_time', 'employment_status' => $tenure,
            'college' => 'College of Education', 'team' => 'Student Services', 'biometric_id' => '201',
            'tin' => '000-000-201', 'sss_no' => '00-0000201-0', 'philhealth_no' => '00-0000201-0',
            'pagibig_no' => '0000-0000-0201', 'peraa_no' => 'PERAA-0201', 'bank_account_no' => '00000201',
            'father_name' => 'Manuel Santos', 'father_occupation' => 'Engineer', 'father_is_living' => false,
            'mother_name' => 'Marta Santos', 'mother_occupation' => 'Teacher', 'mother_is_living' => true,
            'height_cm' => '166.50', 'weight_lbs' => '129.25', 'blood_type' => 'AB-',
            'distinguishing_marks' => 'Small birthmark on left wrist.',
            'remarks' => 'Emergency contact prefers a phone call. Profile details reviewed with HR.',
        ]);
        app(EmployeeService::class)->addContract($employee, [
            'position_id' => $position->id, 'employment_status' => EmploymentStatus::Regular,
            'starts_on' => '2025-06-01', 'ends_on' => '2027-05-31', 'pay_basis' => PayBasis::Monthly, 'rate' => 28000,
        ]);

        $officer = $this->userWithRole('hr_officer');
        $this->actingAs($officer);
        $employee->previousEmployments()->create([
            'company_name' => 'Harbor View Hotel', 'address' => '58 Port Road', 'phone_number' => '09170008910',
            'position' => 'Guest Services Manager', 'office_department' => 'Front Office',
            'started_on' => '2019-07-15', 'ended_on' => '2024-05-24',
        ]);
        $employee->educationRecords()->create([
            'school_name' => 'Sample College of Davao', 'school_address' => '7 University Avenue',
            'education_level' => 'College', 'degree_program' => 'BS Hospitality Management', 'honors_awards' => 'Cum laude',
            'graduated_on' => '2012-03-30',
        ]);
        $this->assertSame(2012, $employee->educationRecords()->sole()->year_graduated);

        Livewire::test(EditEmployee::class, ['record' => $employee->getRouteKey()])
            ->fillForm(['personnel_details' => [
                'address' => ['barangay' => 'Sample Barangay', 'city' => 'Sample City', 'province' => 'Sample Province', 'country' => 'Philippines', 'postal_code' => '8000'],
                'emergency' => ['relationship' => 'Spouse', 'address' => '15 Sample Lane', 'home_phone' => '082-555-0123', 'office_phone' => '082-555-0456'],
                'skills' => [['name' => 'Hospitality Management', 'years' => '4.5', 'level' => 'Expert']],
                'languages' => [['name' => 'Filipino', 'fluency' => 'Fluent', 'speak' => true, 'read' => true, 'write' => true]],
            ]])->call('save')->assertHasNoFormErrors();
        $employee->refresh();
        $this->assertSame('Hospitality Management', $employee->personnel_details['skills'][0]['name']);
        $this->assertStringNotContainsString('Hospitality Management', $employee->getRawOriginal('personnel_details'));
        $this->get(Personnel::getUrl(['employee' => $employee->id]))->assertOk()
            ->assertSeeInOrder(['Personnel Data 201 File', 'Personal Data', 'Contact Information', 'Emergency Contact Information',
                'Previous Employers', 'Educational Record', 'Skills', 'Languages'])
            ->assertSee(['000-000-201', 'Sample Barangay', 'Spouse', '082-555-0456', 'Harbor View Hotel', 'Front Office',
                'Sample College of Davao', '7 University Avenue', 'Mar 30, 2012', 'Hospitality Management', 'Expert', 'Fluent'])
            ->assertSee('data:image/jpeg;base64,', escape: false);
        $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))->assertOk()->assertSee('Print 201 File');
        $response = $this->get(route('documents.employee-201', $employee))->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('~/Subtype\s*/Image~', $pdf);
        $this->assertStringContainsString('inline;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('employee-201-hr-201.pdf', $response->headers->get('Content-Disposition'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        $audit = Audit::query()->where('event', 'opened_201_file')->where('auditable_type', Employee::class)
            ->where('auditable_id', $employee->id)->sole();
        $this->assertSame($officer->id, (int) $audit->user_id);
        $this->assertSame(['document' => 'Employee 201 file'], $audit->new_values);
    }

    public function test_the_201_file_requires_profile_access_and_permission_to_view_sensitive_details(): void
    {
        $employee = $this->hire([
            'tin' => '000-555-888', 'father_name' => 'Restricted Family Name', 'nationality' => 'Restricted Nationality',
            'personnel_details' => ['skills' => [['name' => 'Restricted skill']], 'address' => ['barangay' => 'Restricted barangay']],
        ]);
        $url = route('documents.employee-201', $employee);

        $this->get($url)->assertRedirect('/admin/login');

        $this->actingAs($this->userWithRole('school_head'));
        $this->get(EmployeeResource::getUrl('view', ['record' => $employee]))->assertOk()->assertDontSee('Print 201 File');
        $this->get(Personnel::getUrl(['employee' => $employee->id]))->assertOk()
            ->assertSee(['Personnel Data 201 File', $employee->employee_no])
            ->assertDontSee('Print 201 File')->assertDontSee('000-555-888')->assertDontSee('Restricted Family Name')
            ->assertDontSee('Restricted Nationality')->assertDontSee('Restricted skill')->assertDontSee('Restricted barangay');
        $this->get($url)->assertForbidden();

        $staff = User::factory()->create();
        $staff->givePermissionTo(['hr.view', 'hr.manage']);
        $this->actingAs($staff)->get($url)->assertForbidden();
        $this->assertDatabaseMissing('audits', ['event' => 'opened_201_file']);
    }
}
