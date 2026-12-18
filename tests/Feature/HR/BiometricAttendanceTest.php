<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Filament\Pages\BiometricEnrollmentPage;
use App\Modules\HR\Filament\Pages\BiometricPunchHistory;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceBiometricEnrollment;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceDtr;
use App\Modules\HR\Filament\Pages\SecurityMaintenanceFiles;
use App\Modules\HR\Filament\Pages\SecurityMaintenancePunchHistory;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\Employees\Pages\CreateSecurityMaintenance;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\BiometricEnrollment;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\AttendanceService;
use App\Modules\HR\Services\BiometricEnrollmentService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class BiometricAttendanceTest extends HrTestCase
{
    public function test_hr_can_save_and_remove_each_employee_credential_independently(): void
    {
        $fingerprint = $this->fakeScanner();
        $employee = $this->hire();
        $this->actingAs($this->userWithRole('hr_officer'));

        $this->get(BiometricEnrollmentPage::getUrl(['screen' => 'rfid']))->assertOk()->assertSee('Assign RFID Card');
        $cardPage = Livewire::withQueryParams(['screen' => 'rfid'])->test(BiometricEnrollmentPage::class)
            ->assertFormFieldIsVisible('card_code')->assertActionDoesNotExist('enrollFingerprint')
            ->fillForm(['person_type' => 'employee', 'person_id' => $employee->id, 'card_code' => '00123456'])
            ->callAction('assignCard')->assertHasNoActionErrors()->assertNotified('RFID card assigned');

        $enrollment = BiometricEnrollment::query()->sole();
        $this->assertSame($employee->id, $enrollment->employee_id);
        $this->assertSame('3456', $enrollment->card_suffix);
        $this->assertSame('00123456', $enrollment->card_number);
        $this->assertNotSame('00123456', DB::table('biometric_enrollments')->value('card_number'));
        $this->assertArrayNotHasKey('card_number', $enrollment->toArray());
        $this->assertFalse(DB::table('audits')->where('auditable_type', $enrollment->getMorphClass())
            ->whereNotNull('new_values->card_number')->exists());
        $this->assertNull($enrollment->fingerprint);
        $this->post(route('biometric-kiosk.punch'), ['card_code' => '00123456'])
            ->assertSessionHasErrors(['card_code' => 'This card is assigned. Ask HR to enroll your fingerprint before recording attendance.']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('biometric_punches', 0);

        $this->get(BiometricEnrollmentPage::getUrl())->assertOk()->assertSee('Fingerprint Enrollment');
        $fingerprintPage = Livewire::withQueryParams([])->test(BiometricEnrollmentPage::class)
            ->assertFormFieldIsHidden('card_code')->assertActionDoesNotExist('assignCard')
            ->fillForm(['person_type' => 'employee', 'person_id' => $employee->id])
            ->assertDontSee('Show RFID number')
            ->callAction('enrollFingerprint')->assertHasNoActionErrors()->assertNotified('Fingerprint enrolled');

        $enrollment->refresh();
        $this->assertSame('3456', $enrollment->card_suffix);
        $this->assertTrue(hash_equals($fingerprint, $enrollment->fingerprint));
        $this->assertFalse(hash_equals($fingerprint, DB::table('biometric_enrollments')->value('fingerprint')));
        $this->assertArrayNotHasKey('fingerprint', $enrollment->toArray());
        $this->assertArrayNotHasKey('card_hash', $enrollment->toArray());

        $cardPage->callAction('removeCard')->assertHasNoActionErrors()->assertNotified('RFID card removed');
        $enrollment->refresh();
        $this->assertNull($enrollment->card_hash);
        $this->assertNull($enrollment->card_number);
        $this->assertTrue(hash_equals($fingerprint, $enrollment->fingerprint));

        $cardPage->fillForm(['card_code' => '00998877'])
            ->callAction('assignCard')->assertHasNoActionErrors();
        $this->assertTrue(hash_equals($fingerprint, $enrollment->refresh()->fingerprint));
        $fingerprintPage->callAction('removeFingerprint')->assertHasNoActionErrors()->assertNotified('Fingerprint removed');
        $enrollment->refresh();
        $this->assertSame('8877', $enrollment->card_suffix);
        $this->assertNull($enrollment->fingerprint);
        Http::assertSentCount(1);

        $cardPage->callAction('removeCard')->assertHasNoActionErrors();
        $enrollment->refresh();
        $this->assertNull($enrollment->card_hash);
        $this->assertNotNull($enrollment->revoked_at);
    }

    public function test_hr_can_toggle_a_saved_rfid_number_and_rescan_an_older_card(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $otherEmployee = $this->hire();
        $cardPage = Livewire::withQueryParams(['screen' => 'rfid'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_id' => $employee->id])
            ->assertSee('No card assigned')->assertDontSee('Show RFID number');

        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($employee, '00123456');
        $service->assignCard($otherEmployee, '00998877');
        $enrollment = $service->enrollmentFor($employee);
        $enrollment->update(['card_number' => null]);

        $cardPage->set('showCardNumber', true)
            ->assertSeeInOrder(['Assigned card', 'Ending in 3456', 'Tap the same RFID card and select Save RFID card']);
        $cardPage->fillForm(['card_code' => '00123456'])->callAction('assignCard')
            ->assertHasNoActionErrors()->assertSet('showCardNumber', false)
            ->assertSeeInOrder(['Assigned card', 'Ending in 3456', 'Show RFID number'])->assertDontSee('00123456')
            ->assertSeeHtml('wire:model.live="showCardNumber"')
            ->set('showCardNumber', true)
            ->assertSeeInOrder(['Assigned card', '00123456', 'Show RFID number'])->assertDontSee('Ending in 3456')
            ->set('showCardNumber', false)->assertSee('Ending in 3456')->assertDontSee('00123456')
            ->set('showCardNumber', true);
        $cardPage->fillForm(['person_id' => $otherEmployee->id])
            ->assertSeeInOrder(['Assigned card', 'Ending in 8877'])->assertDontSee(['00123456', '00998877']);

        $this->assertSame($enrollment->id, $service->findByCard('00123456')->id);
    }

    public function test_a_student_assistant_fingerprint_can_be_enrolled_before_assigning_a_card(): void
    {
        $this->fakeScanner();
        $this->actingAs($this->userWithRole('hr_officer'));
        $student = Student::factory()->create();

        Livewire::test(BiometricEnrollmentPage::class)
            ->fillForm(['person_type' => 'student-assistant', 'person_id' => $student->id])
            ->callAction('enrollFingerprint')->assertHasNoActionErrors();

        $enrollment = BiometricEnrollment::query()->sole();
        $this->assertSame($student->id, $enrollment->student_id);
        $this->assertTrue($enrollment->hasFingerprint());
        $this->assertNull($enrollment->card_hash);

        Livewire::withQueryParams(['screen' => 'rfid'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_type' => 'student-assistant', 'person_id' => $student->id, 'card_code' => '00335511'])
            ->callAction('assignCard')->assertHasNoActionErrors();

        $this->assertTrue($enrollment->refresh()->isEnrolled());
        Http::assertSentCount(1);
    }

    public function test_a_duplicate_card_can_only_be_reassigned_after_it_is_removed(): void
    {
        $this->fakeScanner();
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire();
        $student = Student::factory()->create();
        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($employee, '00335511');

        try {
            $service->assignCard($student, '00335511');
            $this->fail('Expected the duplicate card to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('card_code', $exception->errors());
        }

        $service->removeCard($employee);
        $service->assignCard($student, '00335511');
        $this->assertSame($student->id, $service->findByCard('00335511')->student_id);
        Http::assertNothingSent();
    }

    public function test_hr_can_enable_and_remove_an_rfid_only_exception_for_each_person(): void
    {
        $this->travelTo('2026-12-07 08:00:00');
        $this->fakeScanner();
        $officer = $this->userWithRole('hr_officer');
        $this->actingAs($officer);
        $employee = $this->hire();
        $assistant = Student::factory()->create();
        $enrollments = app(BiometricEnrollmentService::class);

        Livewire::withQueryParams(['screen' => 'bypass'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_id' => $employee->id])->assertSee('Assign an RFID card first.')
            ->assertActionDisabled('enableBypass');
        $enrollments->assignCard($employee, '00163501');
        $enrollments->assignCard($assistant, '00163502');

        $page = Livewire::withQueryParams(['screen' => 'bypass'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_id' => $employee->id])
            ->callAction('enableBypass')->assertHasNoActionErrors()->assertSee('Enabled')
            ->assertNotified('Fingerprint bypass enabled');

        $kiosk = route('biometric-kiosk.punch');
        $this->postJson($kiosk, ['card_code' => '00163501'])->assertOk()->assertJsonPath('direction', 'Time In');
        $this->postJson($kiosk, ['card_code' => '00163502'])->assertUnprocessable();
        $page->fillForm(['person_type' => 'student-assistant', 'person_id' => $assistant->id])
            ->callAction('enableBypass')->assertHasNoActionErrors()->assertNotified('Fingerprint bypass enabled');
        $this->postJson($kiosk, ['card_code' => '00163502'])->assertOk()->assertJsonPath('direction', 'Time In');

        $employeeEnrollment = $enrollments->enrollmentFor($employee);
        $assistantEnrollment = $enrollments->enrollmentFor($assistant);
        $this->assertDatabaseHas('audits', [
            'auditable_type' => $employeeEnrollment->getMorphClass(),
            'auditable_id' => $employeeEnrollment->id,
            'user_id' => $officer->id,
            'new_values->fingerprint_bypass' => true,
        ]);
        $this->assertTrue($employeeEnrollment->punches()->sole()->fingerprint_bypassed);
        $this->assertTrue($assistantEnrollment->punches()->sole()->fingerprint_bypassed);
        $this->assertDatabaseHas('attendance_logs', ['employee_id' => $employee->id, 'time_in' => '08:00:00']);
        $this->get(BiometricPunchHistory::getUrl())->assertOk()->assertSee('Bypassed');

        $page->fillForm(['person_type' => 'employee', 'person_id' => $employee->id])
            ->callAction('removeBypass')->assertHasNoActionErrors()->assertNotified('Fingerprint bypass removed');
        $this->postJson($kiosk, ['card_code' => '00163501'])->assertUnprocessable()->assertJsonValidationErrors('card_code');
        $this->assertFalse($employeeEnrollment->refresh()->fingerprint_bypass);
        $this->assertTrue($assistantEnrollment->refresh()->fingerprint_bypass);

        $enrollments->removeCard($assistant);
        $this->assertFalse($assistantEnrollment->refresh()->fingerprint_bypass);
        $this->postJson($kiosk, ['card_code' => '00163502'])->assertUnprocessable()->assertJsonValidationErrors('card_code');
        Http::assertNothingSent();
        $this->assertDatabaseCount('biometric_punches', 2);
    }

    public function test_bypass_list_shows_enabled_employees_and_student_assistants_separately(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $employee = $this->hire(['employee_no' => 'BYPASS-10001']);
        $otherEmployee = $this->hire(['employee_no' => 'BYPASS-10002']);
        $assistant = Student::factory()->create(['student_no' => 'BYPASS-20001']);
        $enrollments = app(BiometricEnrollmentService::class);
        $enrollments->assignCard($employee, '00754601');
        $enrollments->assignCard($otherEmployee, '00754602');
        $enrollments->assignCard($assistant, '00754603');
        $enrollments->setFingerprintBypass($employee, true);
        $enrollments->setFingerprintBypass($assistant, true);

        $toggle = TestAction::make('toggleBypassedPeople')->schemaComponent('bypassedPeopleActions', schema: 'content');
        $page = Livewire::withQueryParams(['screen' => 'bypass'])->test(BiometricEnrollmentPage::class)
            ->assertSee('Show all bypassed')->assertDontSee($employee->employee_no)
            ->callAction($toggle)->assertSeeInOrder([
                'Employees with bypass enabled', 'Employee ID', $employee->employee_no, $employee->full_name,
                'Student assistants with bypass enabled', 'Student ID', $assistant->student_no, $assistant->full_name,
            ])
            ->assertDontSee($otherEmployee->employee_no)
            ->assertDontSee(['00754601', '00754603']);

        $page->fillForm(['person_id' => $employee->id])->callAction('removeBypass')->assertHasNoActionErrors()
            ->fillForm(['person_id' => null])
            ->assertSeeInOrder(['Employees with bypass enabled', 'No bypasses enabled.', 'Student assistants with bypass enabled', $assistant->student_no])
            ->assertDontSee($employee->employee_no)
            ->callAction($toggle)->assertDontSee('Student assistants with bypass enabled');
    }

    public function test_verified_employee_punches_update_attendance_and_student_assistant_punches_have_history(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 08:00:00'));
        $this->fakeScanner();
        $employee = $this->hire();
        $employee->update(['photo_path' => 'employee-photos/kiosk-test.jpg']);
        $student = Student::factory()->create();
        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($employee, '00123456');
        $service->enrollFingerprint($employee);
        $service->assignCard($student, '00987654');
        $service->enrollFingerprint($student);

        $kiosk = route('biometric-kiosk.punch');
        $this->get(route('biometric-kiosk.show'))->assertOk()->assertSee('Biometric Attendance')
            ->assertSee('Recent Taps')->assertSee('Waiting for a verified tap')->assertSee('Checking attendance…')
            ->assertDontSee('Verify and record attendance')->assertDontSeeHtml('id="attendance-profile"');
        $this->post($kiosk, ['card_code' => '00123456'])->assertSessionHas('punch.direction', 'Time In');
        $this->get(route('biometric-kiosk.show'))->assertOk()->assertSee('8:00:00 AM')
            ->assertSeeHtml('id="attendance-profile"')->assertSee($employee->full_name)
            ->assertSee('Employee ID '.$employee->employee_no)->assertSee('employee-photos/kiosk-test.jpg');
        $this->post($kiosk, ['card_code' => '00123456'])->assertSessionHasErrors('card_code');
        $this->travelTo(Carbon::parse('2026-12-03 08:02:30'));
        $studentResponse = $this->postJson($kiosk, ['card_code' => '00987654'])->assertOk()
            ->assertJsonPath('direction', 'Time In')->assertJsonPath('time', '8:02 AM');
        $studentPunch = $studentResponse->json('profile');
        $this->assertStringContainsString('attendance-profile-student', $studentPunch);
        $this->assertStringContainsString('Student assistant', $studentPunch);
        $this->assertStringContainsString(e($student->full_name), $studentPunch);
        $this->assertStringContainsString('Student ID '.$student->student_no, $studentPunch);
        $this->assertStringNotContainsString('id="attendance-photo"', $studentPunch);
        $this->assertStringContainsString(e($student->full_name), $studentResponse->json('recent_taps'));
        $this->assertStringContainsString(e($employee->full_name), $studentResponse->json('recent_taps'));
        $this->assertStringContainsString('8:02:30 AM', $studentResponse->json('recent_taps'));

        $this->travelTo(Carbon::parse('2026-12-03 18:00:00'));
        $this->post($kiosk, ['card_code' => '00123456'])->assertSessionHas('punch.direction', 'Time Out');
        $this->travelTo(Carbon::parse('2026-12-03 18:00:20'));
        $recentTaps = $this->postJson($kiosk, ['card_code' => '00987654'])->assertOk()
            ->assertJsonPath('direction', 'Time Out')->json('recent_taps');
        $this->assertSame(3, substr_count($recentTaps, '<li>'));
        $this->assertStringNotContainsString('8:00:00 AM', $recentTaps);
        $this->get($kiosk)->assertOk()->assertSeeInOrder(['6:00:20 PM', '6:00:00 PM', '8:02:30 AM'])
            ->assertDontSee('8:00:00 AM');
        $this->travelTo(Carbon::parse('2026-12-04 08:00:00'));
        $this->get($kiosk)->assertOk()->assertSee('Waiting for a verified tap')->assertDontSee($employee->full_name);
        $this->assertGuest();
        $this->assertDatabaseCount('biometric_punches', 4);
        $this->assertDatabaseHas('attendance_logs', [
            'employee_id' => $employee->id, 'time_in' => '08:00:00', 'time_out' => '18:00:00', 'source' => 'biometric',
        ]);
        $this->assertDatabaseCount('attendance_logs', 1);
        $this->assertSame(['in', 'out'], $service->enrollmentFor($student)->punches()->orderBy('id')->pluck('direction')->all());

        $this->actingAs($this->userWithRole('hr_officer'))->get(BiometricPunchHistory::getUrl())
            ->assertOk()->assertSee('Student assistant')->assertSee($student->full_name)->assertSee($employee->full_name);
    }

    public function test_failed_verification_and_inactive_profiles_do_not_record_attendance(): void
    {
        $this->fakeScanner(score: 2);
        $employee = $this->hire();
        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($employee, '00123456');
        $service->enrollFingerprint($employee);

        $url = route('biometric-kiosk.punch');
        $kiosk = route('biometric-kiosk.show');
        $rejected = $this->from($kiosk)->post($url, ['card_code' => '00123456'])
            ->assertRedirect($kiosk)->assertSessionHasErrors('card_code')
            ->assertSessionMissing('_old_input.card_code');
        $sessionCookie = config('session.cookie');
        $this->withCookie($sessionCookie, $rejected->getCookie($sessionCookie)->getValue())
            ->get($kiosk)->assertOk()->assertSee('The fingerprint did not match.')
            ->assertSee('Waiting for a verified tap')
            ->assertDontSee('00123456')->assertDontSeeHtml('id="attendance-profile"');
        $employee->update(['employment_status' => EmploymentStatus::Resigned]);
        $this->post($url, ['card_code' => '00123456'])->assertSessionHasErrors('card_code');
        $this->assertDatabaseCount('biometric_punches', 0);
        $this->assertDatabaseCount('attendance_logs', 0);
        Http::assertSentCount(3);
    }

    public function test_punches_preserve_manually_corrected_attendance(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 09:00:00'));
        $this->fakeScanner();
        $employee = $this->hire();
        $service = app(BiometricEnrollmentService::class);
        $service->assignCard($employee, '00123456');
        $service->enrollFingerprint($employee);
        $manual = app(AttendanceService::class)->record($employee, '2026-12-03', '07:55:00', '18:05:00', 'manual');

        $this->post(route('biometric-kiosk.punch'), ['card_code' => '00123456'])
            ->assertSessionHas('punch.direction', 'Time In');
        $this->assertDatabaseCount('biometric_punches', 1);
        $this->assertSame('07:55:00', $manual->fresh()->time_in);
        $this->assertSame('manual', AttendanceLog::query()->sole()->source);
    }

    public function test_staff_permissions_and_the_local_workstation_are_required(): void
    {
        $this->get(BiometricEnrollmentPage::getUrl())->assertRedirect('/admin/login');
        $this->actingAs($this->userWithRole('teacher'))->get(BiometricEnrollmentPage::getUrl())->assertForbidden();
        $this->get(BiometricEnrollmentPage::getUrl(['screen' => 'rfid']))->assertForbidden();
        $this->get(BiometricPunchHistory::getUrl())->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get(route('biometric-kiosk.show'))->assertForbidden();
    }

    public function test_security_maintenance_personnel_use_the_kiosk_and_print_an_overnight_cutoff(): void
    {
        $this->fakeScanner();
        $guard = $this->securityPersonnel(SecurityMaintenanceType::Guard, 'Guardfixture');
        $maintenance = $this->securityPersonnel(SecurityMaintenanceType::Maintenance, 'Maintenancefixture');
        $staff = $this->hire();
        $enrollment = app(BiometricEnrollmentService::class);
        $enrollment->assignCard($guard, '00123456');
        $enrollment->enrollFingerprint($guard);
        $enrollment->assignCard($maintenance, '00998877');
        $enrollment->enrollFingerprint($maintenance);

        $this->travelTo('2026-12-15 20:00:00');
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00123456'])
            ->assertOk()->assertJsonPath('direction', 'Time In')
            ->assertJsonPath('profile', fn (string $html): bool => str_contains($html, 'Security Guard') && str_contains($html, 'Personnel ID'));
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00998877'])
            ->assertOk()->assertJsonPath('profile', fn (string $html): bool => str_contains($html, 'Maintenance'));
        $this->travelTo('2026-12-16 08:00:00');
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00123456'])
            ->assertOk()->assertJsonPath('direction', 'Time Out');

        $filters = ['designation' => 'guard', 'month' => '2026-12', 'cutoff' => 1, 'approved_by' => 'Duty Supervisor'];
        $this->actingAs($this->userWithRole('teacher'))
            ->get(route('documents.security-maintenance-dtr', $filters))->assertForbidden();

        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get(SecurityMaintenanceResource::getUrl())->assertOk()
            ->assertSee($guard->full_name)->assertSee($maintenance->full_name)->assertDontSee($staff->full_name);
        $this->get(EmployeeResource::getUrl())->assertOk()->assertDontSee($guard->full_name);
        $this->assertDatabaseMissing('employees', ['last_name' => 'Guardfixture']);
        $this->get(SecurityMaintenanceDtr::getUrl())->assertOk()->assertSee('Generate DTR');
        $this->get(BiometricPunchHistory::getUrl())->assertOk()->assertDontSee($guard->full_name);
        $this->get(SecurityMaintenancePunchHistory::getUrl())->assertOk()->assertSee($guard->full_name);
        Livewire::withQueryParams(['screen' => 'rfid'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_type' => 'security-maintenance', 'person_id' => $guard->id, 'card_code' => '00123456'])
            ->callAction('assignCard')->assertHasNoActionErrors();
        Livewire::withQueryParams(['screen' => 'fingerprint'])->test(BiometricEnrollmentPage::class)
            ->fillForm(['person_type' => 'security-maintenance', 'person_id' => $guard->id])
            ->callAction('enrollFingerprint')->assertHasNoActionErrors();
        $this->assertDatabaseHas('biometric_enrollments', ['employee_id' => null, 'student_id' => null, 'security_maintenance_id' => $guard->id]);
        Livewire::withQueryParams(['report' => 'maintenance-dtr'])->test(SecurityMaintenanceDtr::class)
            ->set('cutoff', 1)->set('personnelId', $maintenance->id)
            ->callAction(TestAction::make('generate')->schemaComponent('dtrReportActions', schema: 'content'))
            ->assertHasNoActionErrors()->assertNoRedirect()
            ->assertSee(route('documents.security-maintenance-dtr', [
                'designation' => 'maintenance', 'personnel_id' => $maintenance->id, 'month' => '2026-12', 'cutoff' => 1,
                'report' => 'maintenance-dtr', 'cards_per_page' => 4,
            ], absolute: false));
        EdtrHoliday::query()->create(['holiday_date' => '2026-12-15', 'name' => 'Fixture Holiday']);
        $this->get(route('documents.security-maintenance-201', $guard))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Livewire::test(SecurityMaintenanceFiles::class)->set('personnelId', $guard->id)->assertSee($guard->full_name);
        $this->get(route('documents.security-maintenance-dtr', $filters))->assertOk()
            ->assertSee(['Security Guard DTR', $guard->full_name, 'Dec 16, 2026 8:00 AM', '12.00', 'Duty Supervisor', 'Fixture Holiday'])
            ->assertDontSee($maintenance->full_name);
        $this->get(route('documents.security-maintenance-dtr', [...$filters, 'cutoff' => 2]))
            ->assertOk()->assertSee('No attendance punches in this period.');
        $this->get(route('documents.security-maintenance-dtr', [...$filters, 'personnel_id' => $maintenance->id]))->assertNotFound();
    }

    public function test_security_maintenance_personal_data_requires_a_designation(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));
        $form = Livewire::test(CreateSecurityMaintenance::class)->fillForm([
            'personnel_no' => 'G-NEW-01', 'first_name' => 'Test', 'last_name' => 'Guard',
            'sex' => 'male', 'date_hired' => '2026-12-01',
        ])->call('create')->assertHasFormErrors(['designation' => 'required']);
        $form->fillForm(['designation' => 'guard'])->call('create')->assertHasNoFormErrors();

        $employee = SecurityMaintenancePerson::query()->where('personnel_no', 'G-NEW-01')->sole();
        $this->assertSame(SecurityMaintenanceType::Guard, $employee->designation);
        $form->assertRedirect(SecurityMaintenanceResource::getUrl('view', ['record' => $employee]));
    }

    public function test_legacy_security_maintenance_cards_need_fingerprints_and_preserve_existing_assignments(): void
    {
        $this->fakeScanner();
        $guard = $this->securityPersonnel(SecurityMaintenanceType::Guard, 'Guardcard');
        $guard->forceFill(['legacy_guard_id' => 'G-001'])->save();
        $maintenance = $this->securityPersonnel(SecurityMaintenanceType::Maintenance, 'Maintenancecard');
        $maintenance->forceFill(['legacy_guard_id' => 'M-001'])->save();
        $service = app(BiometricEnrollmentService::class);

        $this->assertSame('assigned', $service->importSecurityMaintenanceCard('G-001', '00001234', dryRun: true));
        $this->assertNull($service->enrollmentFor($guard));
        $this->assertSame('assigned', $service->importSecurityMaintenanceCard('G-001', '00001234', dryRun: false));
        $this->assertSame('conflicts', $service->importSecurityMaintenanceCard('M-001', '00001234', dryRun: false));
        $this->assertSame('assigned', $service->importSecurityMaintenanceCard('M-001', '00005678', dryRun: false));
        $this->assertSame('conflicts', $service->importSecurityMaintenanceCard('G-001', '00009000', dryRun: false));

        $card = $service->findByCard('00001234');
        $this->assertSame($guard->id, $card->security_maintenance_id);
        $this->assertSame('00001234', $card->card_number);
        $this->assertNotSame('00001234', DB::table('biometric_enrollments')->where('id', $card->id)->value('card_number'));
        $this->assertFalse($card->canRecordAttendance());
        $this->assertFalse($card->hasFingerprint());
        $this->assertFalse($card->fingerprint_bypass);
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00001234'])
            ->assertUnprocessable()->assertJsonValidationErrors('card_code');
        $this->assertDatabaseCount('biometric_punches', 0);
        Http::assertNothingSent();

        $service->enrollFingerprint($guard);
        $this->assertSame('unchanged', $service->importSecurityMaintenanceCard('G-001', '00001234', dryRun: false));
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00001234'])
            ->assertOk()->assertJsonPath('direction', 'Time In');

        $service->removeCard($maintenance);
        $this->assertSame('conflicts', $service->importSecurityMaintenanceCard('M-001', '00005678', dryRun: false));
        $this->assertNull($service->findByCard('00005678'));
    }

    public function test_security_maintenance_enrollment_links_default_to_guard_and_maintenance(): void
    {
        $rfid = SecurityMaintenanceBiometricEnrollment::getUrl(['screen' => 'rfid']);
        $fingerprint = SecurityMaintenanceBiometricEnrollment::getUrl(['screen' => 'fingerprint']);
        $bypass = SecurityMaintenanceBiometricEnrollment::getUrl(['screen' => 'bypass']);
        $this->actingAs($this->userWithRole('teacher'))->get($rfid)->assertForbidden();
        $this->get($fingerprint)->assertForbidden();
        $this->get($bypass)->assertForbidden();

        $this->actingAs($this->userWithRole('hr_officer'));
        $this->get(SecurityMaintenanceDtr::getUrl())->assertOk()
            ->assertSee('Security & Maintenance Management')->assertSee($rfid)->assertSee($fingerprint)->assertSee($bypass);
        $this->get($bypass)->assertOk()->assertSee('Fingerprint Bypass');

        foreach (['rfid', 'fingerprint', 'bypass'] as $screen) {
            Livewire::withQueryParams(['screen' => $screen])->test(SecurityMaintenanceBiometricEnrollment::class)
                ->assertSet('data.person_type', 'security-maintenance');
            Livewire::withQueryParams(['screen' => $screen])->test(BiometricEnrollmentPage::class)
                ->assertSet('data.person_type', 'employee');
        }
    }

    private function securityPersonnel(SecurityMaintenanceType $designation, string $name): SecurityMaintenancePerson
    {
        return SecurityMaintenancePerson::query()->create([
            'personnel_no' => $name,
            'first_name' => 'Test',
            'last_name' => $name,
            'designation' => $designation,
            'sex' => 'female',
            'date_hired' => '2024-06-03',
        ]);
    }

    private function fakeScanner(int $score = 60): string
    {
        $fingerprint = base64_encode(str_repeat('F', 320 * 480));
        Http::preventStrayRequests()->fake([
            'http://127.0.0.1:8090/api/capture' => Http::response(['errorCode' => 0, 'templateBase64' => $fingerprint]),
            'http://127.0.0.1:8090/api/match' => Http::response(['score' => $score]),
        ]);

        return $fingerprint;
    }
}
