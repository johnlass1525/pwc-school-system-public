<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Pages\OfficialBusiness;
use App\Modules\HR\Filament\Pages\Personnel;
use App\Modules\HR\Filament\Pages\PersonnelBatchPrint;
use App\Modules\HR\Filament\Pages\PersonnelMaintenance;
use App\Modules\HR\Filament\Pages\PreviousEmploymentRecord;
use App\Modules\HR\Filament\Pages\ServiceRecordAndEducation;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;

class PersonnelMenuTest extends HrTestCase
{
    public function test_hr_personnel_menu_follows_the_reference_order_and_links_every_page(): void
    {
        $staff = $this->userWithRole('hr_officer');
        $staff->givePermissionTo(['page.registrar.faculty_subjects', 'registrar.view']);
        $this->actingAs($staff);

        $response = $this->get(EmployeeResource::getUrl())->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $sidebar = new DOMXPath($document);
        $hrMenu = '//li[@data-group-label="HR"]/ul';
        $menu = $sidebar->query($hrMenu.'/li[@data-sidebar-section="personnel"]/details[@open]')->item(0);

        $this->assertNotNull($menu);
        $this->assertSame('Personnel', $sidebar->query('./summary', $menu)->item(0)->getAttribute('aria-label'));
        $labels = collect(iterator_to_array($sidebar->query('./ul/li/*', $menu)))->map(fn ($item) => trim($item->textContent))->all();
        $this->assertSame([
            '201 File', '201 File (Batch Print)', 'Manage Team', 'Personal Data', 'Contact Info',
            "Spouse / Children's Data", 'Previous Employment', 'Service Record', 'Education',
            'Awards / Citations / Recognitions', 'Scholarships / Research Works', 'Licenses', 'Exams Taken',
            'Skills', 'Trainings', 'Official Business', 'Languages', 'Group Affiliations',
            'Extra Activities / Services', 'Offenses', 'Exit Interview / Separation', 'Re-Hire Employee',
            'Upload Employee Picture', 'Assign RFID Card', 'Fingerprint Enrollment', 'Subjects To Handle', 'Salary/Benefits/Incentives Mgmt',
        ], $labels);
        $this->assertSame('Personal Data', trim($sidebar->query('.//a[@aria-current="page"]', $menu)->item(0)->textContent));
        $this->assertCount(0, $sidebar->query('.//*[contains(@class, "fi-sidebar-item-grouped-border")]', $menu));
        $this->assertCount(0, $sidebar->query('./ul/li/*[@aria-disabled="true"]', $menu));
        foreach (PersonnelScreen::cases() as $screen) {
            if ($screen === PersonnelScreen::Relations) {
                continue;
            }

            $url = $screen === PersonnelScreen::BatchPrint ? PersonnelBatchPrint::getUrl() : PersonnelMaintenance::getUrl(['screen' => $screen->value]);
            $this->assertCount(1, $sidebar->query('.//a[@href="'.$url.'"]', $menu));
        }
        $this->assertCount(0, $sidebar->query($hrMenu.'/li/a[@href="'.EmployeeResource::getUrl().'"]'));
        $this->assertCount(1, $sidebar->query('.//a[@href="'.OfficialBusiness::getUrl().'"]', $menu));
        $this->assertCount(1, $sidebar->query('.//a[@href="'.BiometricEnrollmentPage::getUrl(['screen' => 'rfid']).'"]', $menu));
        $this->assertCount(1, $sidebar->query('.//a[@href="'.BiometricEnrollmentPage::getUrl().'"]', $menu));
        $this->assertCount(1, $sidebar->query('.//a[@href="'.FacultySubjects::getUrl().'"]', $menu));
        $this->assertCount(1, $sidebar->query($hrMenu.'/li[@data-leave-section]/details/summary[@aria-label="Leave Application"]'));
    }

    public function test_personnel_shortcuts_target_existing_employee_workflows(): void
    {
        $employee = $this->hire();
        $this->actingAs($this->userWithRole('hr_officer'));
        $edit = EmployeeResource::getUrl('edit', ['record' => $employee]);
        $profile = EmployeeResource::getUrl('view', ['record' => $employee]);
        $contracts = EmployeeResource::getUrl('view', ['record' => $employee, 'relation' => 0]);

        foreach ([
            '201-file' => $profile,
            'manage-team' => $edit.'#current-employment',
            'contact-info' => $edit.'#contact-info',
            'separation' => $profile,
            'employee-picture' => $edit.'#employee-photo',
            'salary-benefits' => $contracts.'#employee-contracts',
        ] as $screen => $destination) {
            $this->get(Personnel::getUrl(['screen' => $screen, 'employee' => $employee->id]))
                ->assertOk()->assertSee($employee->employee_no)->assertSee($destination);
        }

        $this->get(Personnel::getUrl(['employee' => $employee->id]))->assertSee(route('documents.employee-201', $employee));
        $this->get($edit)->assertOk()->assertSeeHtml('id="contact-info"')->assertSeeHtml('id="employee-photo"')
            ->assertSeeHtml('id="current-employment"');
        Livewire::withoutLazyLoading();
        $this->get($contracts)->assertOk()->assertSeeHtml('id="employee-contracts"')
            ->assertSee('New contract');
    }

    public function test_service_record_and_education_links_open_the_matching_records(): void
    {
        $employee = $this->hire();
        $employee->serviceRecords()->create(['position' => 'School Records Coordinator', 'started_on' => '2024-06-03']);
        $employee->educationRecords()->create(['school_name' => 'Sample Learning Institute', 'education_level' => 'College']);
        $this->actingAs($this->userWithRole('hr_officer'));

        $this->get(PreviousEmploymentRecord::getUrl())->assertOk();
        $this->get(ServiceRecordAndEducation::getUrl(['screen' => 'service-record', 'employee' => $employee->id]))
            ->assertOk()->assertSee('School Records Coordinator')->assertDontSee('Sample Learning Institute');
        $this->get(ServiceRecordAndEducation::getUrl(['screen' => 'education', 'employee' => $employee->id]))
            ->assertOk()->assertSee('Sample Learning Institute')->assertDontSee('School Records Coordinator');
        $this->get(ServiceRecordAndEducation::getUrl(['employee' => $employee->id]))
            ->assertOk()->assertSee('Sample Learning Institute')->assertSee('School Records Coordinator');
    }

    public function test_read_only_staff_keep_access_to_personal_data_and_the_201_file(): void
    {
        $employee = $this->hire();
        $this->actingAs($this->userWithRole('school_head'));

        $this->get(Personnel::getUrl(['employee' => $employee->id]))->assertOk()
            ->assertSee('Open employee profile')->assertDontSee('Print 201 File')->assertDontSee('Manage Team');
        $this->get(Personnel::getUrl(['screen' => 'contact-info', 'employee' => $employee->id]))->assertOk()
            ->assertSee('View contact info');
        $this->get(Personnel::getUrl(['screen' => 'employee-picture']))->assertForbidden();
        $this->get(EmployeeResource::getUrl())->assertOk();

        $this->actingAs($this->userWithRole('teacher'));
        $this->get(Personnel::getUrl())->assertForbidden();
    }
}
