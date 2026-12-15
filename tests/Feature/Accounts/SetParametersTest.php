<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Filament\Pages\SetParameters;
use App\Modules\Accounts\Models\SystemParameter;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\BiometricEnrollmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Pages\Grades\GradingSystem;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\SchoolYear;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class SetParametersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
    }

    public function test_all_parameter_pages_open_and_delegated_access_is_screen_specific(): void
    {
        foreach (ParameterScreen::cases() as $screen) {
            $this->get(SetParameters::getUrl(['screen' => $screen->value]))->assertOk()->assertSee($screen->label());
        }

        $staff = User::factory()->create()->givePermissionTo(['accounts.parameters', 'page.'.ParameterScreen::Birthday->permissionKey()]);
        $this->actingAs($staff);
        $birthday = SetParameters::getUrl(['screen' => ParameterScreen::Birthday->value]);
        $this->get($birthday)->assertOk()->assertSee($birthday);
        $this->get(SetParameters::getUrl(['screen' => ParameterScreen::Security->value]))->assertForbidden();
    }

    public function test_birthday_message_is_shown_to_the_staff_member_on_their_birthday(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00'));
        Livewire::withQueryParams(['screen' => 'birthday-message'])->test(SetParameters::class)
            ->fillForm(['message' => 'Happy birthday, {name}!'])->call('save')->assertHasNoFormErrors();

        $staff = User::factory()->create(['name' => 'Sample Teacher'])->assignRole('teacher');
        Employee::factory()->create(['user_id' => $staff->id, 'birthdate' => '1992-12-14']);
        $this->actingAs($staff)->get('/admin')->assertOk()
            ->assertSee('<aside class="pwc-birthday-banner">', false)
            ->assertSee('Happy birthday, Sample Teacher!');
        $this->travel(1)->day();
        $this->get('/admin')->assertOk()
            ->assertDontSee('<aside class="pwc-birthday-banner">', false)
            ->assertDontSee('Happy birthday, Sample Teacher!');
    }

    public function test_locked_curriculum_and_fee_year_are_readable_but_reject_changes(): void
    {
        $year = SchoolYear::query()->create(['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31']);
        $curriculum = Curriculum::query()->create(['department' => Department::College, 'code' => 'C-2026', 'name' => 'College Curriculum']);
        $fee = Fee::query()->create(['school_year_id' => $year->id, 'name' => 'Basic tuition', 'category' => 'tuition', 'basis' => 'fixed', 'amount' => 99]);

        Livewire::withQueryParams(['screen' => 'lock-curriculum'])->test(SetParameters::class)
            ->fillForm(['locked_ids' => [$curriculum->id]])->call('save')->assertHasNoFormErrors();
        Livewire::withQueryParams(['screen' => 'lock-fees'])->test(SetParameters::class)
            ->fillForm(['locked_ids' => [$year->id]])->call('save')->assertHasNoFormErrors();

        try {
            $curriculum->update(['name' => 'Changed curriculum']);
            $this->fail('The locked curriculum accepted a change.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('curriculum', $exception->errors());
        }
        try {
            $fee->update(['amount' => 100]);
            $this->fail('The locked fee accepted a change.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('school_year_id', $exception->errors());
        }
        $this->assertSame('College Curriculum', $curriculum->fresh()->name);
        $this->assertSame('99.00', $fee->fresh()->amount);
        $this->assertSame(2, SystemParameter::query()->count());
        $this->assertSame(2, Audit::query()->where('auditable_type', SystemParameter::class)->where('event', 'created')->count());
    }

    public function test_validity_dates_apply_to_both_staff_portals_and_include_the_last_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-14 09:00:00'));
        $staff = User::factory()->create()->assignRole('teacher');
        $page = Livewire::withQueryParams(['screen' => 'user-account-validity'])->test(SetParameters::class)
            ->fillForm(['account_id' => $staff->id, 'valid_from' => '2026-12-15', 'valid_until' => '2026-12-16'])
            ->call('save')->assertHasNoFormErrors();

        $staff->refresh();
        $this->assertFalse($staff->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse($staff->canAccessFacultyPortal());
        $this->travel(2)->days();
        $this->assertTrue($staff->canAccessFacultyPortal());
        $this->travel(1)->day();
        $this->assertFalse($staff->canAccessFacultyPortal());

        $page->fillForm(['valid_from' => null, 'valid_until' => null])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($staff->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_school_advising_and_document_settings_feed_the_existing_configuration(): void
    {
        Livewire::withQueryParams(['screen' => 'system-setting'])->test(SetParameters::class)
            ->fillForm(['address' => '11 School Road', 'registrar_name' => 'Sample Registrar'])->call('save')->assertHasNoFormErrors();
        Livewire::withQueryParams(['screen' => 'enrollment-advising-rules'])->test(SetParameters::class)
            ->fillForm(['block_requires_section' => true, 'subjects_require_schedule' => true])->call('save')->assertHasNoFormErrors();
        Livewire::withQueryParams(['screen' => 'other-system-setting'])->test(SetParameters::class)
            ->fillForm(['paper' => 'a4', 'hours_per_lec_unit' => 20])->call('save')->assertHasNoFormErrors();

        Route::get('/test-parameter-consumers', fn () => response()->json([
            'address' => config('school.address'), 'registrar' => config('school.registrar_name'), 'paper' => config('school.paper'),
            'hours' => (int) config('curriculum.hours_per_lec_unit'), 'section' => config('curriculum.block_requires_section'),
            'schedule' => config('curriculum.subjects_require_schedule'),
        ]));
        $this->get('/test-parameter-consumers')->assertExactJson([
            'address' => '11 School Road', 'registrar' => 'Sample Registrar', 'paper' => 'a4', 'hours' => 20,
            'section' => true, 'schedule' => true,
        ]);
    }

    public function test_managed_links_hide_sidebar_modules_and_submodules_without_changing_access(): void
    {
        Livewire::withQueryParams(['screen' => 'module-links'])->test(SetParameters::class)
            ->fillForm(['hidden' => ['module:Registrar', 'section:HR/Personnel']])->call('save')->assertHasNoFormErrors();

        $this->get('/admin')->assertOk()->assertDontSeeHtml('data-group-label="Registrar"')
            ->assertDontSeeHtml('data-sidebar-section="personnel"')->assertSee('Manage Module/Submodule Links');
        $this->get(GradingSystem::getUrl())->assertOk();
    }

    public function test_esecurity_saves_independent_kiosk_controls(): void
    {
        Livewire::withQueryParams(['screen' => 'e-security'])->test(SetParameters::class)
            ->fillForm(['employees_enabled' => false, 'assistants_enabled' => true])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['employees_enabled' => false, 'assistants_enabled' => true], app(SystemParameters::class)->get(ParameterScreen::Security));
        $employee = Employee::factory()->create();
        app(BiometricEnrollmentService::class)->assignCard($employee, '00123456');
        $this->postJson(route('biometric-kiosk.punch'), ['card_code' => '00123456'])
            ->assertUnprocessable()->assertJsonValidationErrors(['card_code' => 'Kiosk attendance is currently disabled for this group.']);
        $this->assertDatabaseCount('biometric_punches', 0);
    }
}
