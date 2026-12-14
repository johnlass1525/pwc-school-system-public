<?php

namespace Tests\Feature\Accounts;

use App\Filament\Auth\Login;
use App\Models\User;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountActivity;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

use function Illuminate\Support\defer;

class LoginActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    public function test_staff_can_follow_their_page_visits_and_audited_changes(): void
    {
        $staff = tap(User::factory()->create())->assignRole('teacher');
        $other = tap(User::factory()->create())->assignRole('teacher');
        app(AccountActivity::class)->recordSignIn($other);
        $otherAudit = Audit::query()->where('user_id', $other->id)->where('event', AccountActivity::SIGNED_IN)->sole();
        $this->actingAs($staff);

        $this->get('/admin?test_note=do-not-record-query')->assertOk()->assertSee(LoginActivity::getUrl());
        $this->get(UserResource::getUrl())->assertForbidden();
        $visit = Audit::query()->where('user_id', $staff->id)->where('event', AccountActivity::PAGE_OPENED)->sole();
        $this->assertSame(['module' => 'System', 'page' => 'Dashboard'], $visit->new_values);
        $this->assertNull($visit->url);

        $staff->update(['email' => 'private-activity@example.test']);
        $change = Audit::query()->where('user_id', $staff->id)->where('event', 'updated')->sole();
        $this->get(LoginActivity::getUrl())->assertOk()->assertSee('Page opened')->assertSee('Fields changed')
            ->assertSee('Page visits are kept for 90 days and sign-ins for 12 months.')
            ->assertSee('Email')->assertDontSee('private-activity@example.test');

        Livewire::test(LoginActivity::class)->assertCanSeeTableRecords([$visit, $change])
            ->assertCanNotSeeTableRecords([$otherAudit])
            ->set('tableFilters.user_id.value', $other->id)
            ->assertCanNotSeeTableRecords([$otherAudit]);
    }

    public function test_super_admin_can_review_a_selected_accounts_activity(): void
    {
        $admin = tap(User::factory()->create())->assignRole('super_admin');
        $staff = tap(User::factory()->create())->assignRole('teacher');
        app(AccountActivity::class)->recordSignIn($staff);
        $signIn = Audit::query()->where('user_id', $staff->id)->where('event', AccountActivity::SIGNED_IN)->sole();

        $this->actingAs($admin);
        Livewire::test(LoginActivity::class)->filterTable('user_id', $staff->id)
            ->assertCanSeeTableRecords([$signIn])->assertSee('Signed in');
    }

    public function test_activity_date_range_includes_both_days_and_combines_with_account_and_type(): void
    {
        $admin = User::factory()->create()->assignRole('super_admin');
        $staff = User::factory()->create();
        $other = User::factory()->create();
        $attributes = ['auditable_id' => $staff->id, 'auditable_type' => User::class, 'user_id' => $staff->id, 'user_type' => User::class];
        $signIns = collect(['2026-12-09 23:59:59', '2026-12-10 00:00:00', '2026-12-12 23:59:59', '2026-12-13 00:00:00'])
            ->map(fn (string $time): Audit => Audit::query()->create([...$attributes, 'event' => AccountActivity::SIGNED_IN, 'created_at' => $time]));
        [$before, $first, $last, $after] = $signIns;
        $otherType = Audit::query()->create([...$attributes, 'event' => 'updated', 'created_at' => '2026-12-11 08:00:00']);
        $otherUser = Audit::query()->create([...$attributes, 'user_id' => $other->id, 'event' => AccountActivity::SIGNED_IN, 'created_at' => '2026-12-11 08:00:00']);

        $this->actingAs($admin);
        Livewire::test(LoginActivity::class)->assertSee('From date')->assertSee('To date')->assertSee('Activity type')
            ->filterTable('user_id', $staff->id)
            ->filterTable('kind', 'sign-in')
            ->filterTable('date', ['from' => '2026-12-10', 'to' => '2026-12-12'])
            ->assertCanSeeTableRecords([$first, $last])
            ->assertCanNotSeeTableRecords([$before, $after, $otherType, $otherUser])
            ->filterTable('date', ['from' => null, 'to' => '2026-12-10'])
            ->assertCanSeeTableRecords([$before, $first])->assertCanNotSeeTableRecords([$last, $after])
            ->filterTable('date', ['from' => '2026-12-12', 'to' => null])
            ->assertCanSeeTableRecords([$last, $after])->assertCanNotSeeTableRecords([$before, $first, $otherUser]);
    }

    public function test_print_activity_uses_the_selected_account_and_all_matching_filtered_rows(): void
    {
        $admin = User::factory()->create()->assignRole('super_admin');
        $staff = User::factory()->create(['name' => 'Activity Report Staff']);
        $attributes = ['auditable_id' => $staff->id, 'auditable_type' => User::class, 'user_id' => $staff->id, 'user_type' => User::class];
        foreach (range(1, 30) as $visit) {
            Audit::query()->create([
                ...$attributes, 'event' => AccountActivity::PAGE_OPENED, 'created_at' => '2026-12-12 23:59:59',
                'new_values' => ['module' => 'Registrar', 'page' => 'Printed visit '.$visit],
            ]);
        }
        Audit::query()->create([
            ...$attributes, 'event' => AccountActivity::PAGE_OPENED, 'created_at' => '2026-12-13 00:00:00',
            'new_values' => ['module' => 'Registrar', 'page' => 'Outside selected dates'],
        ]);
        Audit::query()->create([
            ...$attributes, 'user_id' => $admin->id, 'event' => AccountActivity::PAGE_OPENED, 'created_at' => '2026-12-12 08:00:00',
            'new_values' => ['module' => 'Registrar', 'page' => 'Other account visit'],
        ]);
        Audit::query()->create([...$attributes, 'event' => AccountActivity::SIGNED_IN, 'created_at' => '2026-12-12 08:00:00']);

        $url = route('documents.login-activity', [
            'account' => $staff->id, 'from' => '2026-12-10', 'to' => '2026-12-12', 'kind' => 'page',
        ]);
        $this->actingAs($admin);
        Livewire::test(LoginActivity::class)->filterTable('user_id', $staff->id)
            ->filterTable('date', ['from' => '2026-12-10', 'to' => '2026-12-12'])->filterTable('kind', 'page')
            ->assertActionHasUrl('printActivity', $url)->assertActionShouldOpenUrlInNewTab('printActivity')
            ->filterTable('user_id', null)->assertActionDisabled('printActivity');

        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertViewHas('compactTable', true)
            ->assertSee(['Activity Report Staff', '2026-12-10', '2026-12-12', 'Page visits', 'Printed visit 1<', 'Printed visit 30<'], false)
            ->assertSee('Print report')->assertDontSee('Other account visit')->assertDontSee('Outside selected dates')->assertDontSee('Signed in');
    }

    public function test_staff_can_only_print_their_own_activity_and_reports_omit_audit_values(): void
    {
        $staff = User::factory()->create(['name' => 'Own Activity Staff'])->assignRole('teacher');
        $other = User::factory()->create();
        $ownUrl = route('documents.login-activity', ['account' => $staff->id]);
        $this->get($ownUrl)->assertRedirect('/admin/login');

        $this->actingAs($staff);
        $staff->update(['email' => 'private-print-test@example.test']);
        $this->get($ownUrl)->assertOk()->assertSee(['Own Activity Staff', 'Updated', 'Email'])
            ->assertDontSee('private-print-test@example.test');
        $this->get(route('documents.login-activity', ['account' => $other->id]))->assertForbidden();

        $staff->update(['is_active' => false]);
        $this->get($ownUrl)->assertForbidden();
    }

    public function test_cleanup_removes_only_expired_visits_and_sign_ins(): void
    {
        $this->travelTo(Carbon::parse('2028-02-29 02:00:00'));
        $staff = User::factory()->create();
        $attributes = ['auditable_id' => $staff->id, 'auditable_type' => User::class, 'user_id' => $staff->id, 'user_type' => User::class];
        $visitCutoff = '2027-12-01 02:00:00';
        $signInCutoff = '2027-02-28 02:00:00';

        $expiredVisits = array_fill(0, 1001, [...$attributes, 'event' => AccountActivity::PAGE_OPENED, 'created_at' => '2027-12-01 01:59:59']);
        foreach (array_chunk($expiredVisits, 500) as $batch) {
            Audit::query()->insert($batch);
        }
        $expiredSignIn = Audit::query()->create([...$attributes, 'event' => AccountActivity::SIGNED_IN, 'created_at' => '2027-02-28 01:59:59']);

        $retained = collect([
            ['event' => AccountActivity::PAGE_OPENED, 'created_at' => $visitCutoff],
            ['event' => AccountActivity::SIGNED_IN, 'created_at' => $signInCutoff],
            ['event' => AccountActivity::SIGNED_IN, 'created_at' => '2027-06-01 02:00:00'],
            ['event' => 'updated', 'created_at' => '2025-01-01', 'auditable_type' => GradeSheet::class],
            ['event' => 'created', 'created_at' => '2025-01-01', 'auditable_type' => Payment::class],
            ['event' => 'sync', 'created_at' => '2025-01-01'],
        ])->map(fn (array $audit): Audit => Audit::query()->create([...$attributes, ...$audit]));

        $this->artisan('pwc:prune-login-activity')
            ->expectsOutput('Expired records removed (1001 page visits, 1 sign-ins).')
            ->assertSuccessful();

        $this->assertDatabaseMissing('audits', ['id' => $expiredSignIn->id]);
        $this->assertSame(1, Audit::query()->where('event', AccountActivity::PAGE_OPENED)->count());
        foreach ($retained as $audit) {
            $this->assertDatabaseHas('audits', ['id' => $audit->id]);
        }

        $this->artisan('pwc:prune-login-activity')
            ->expectsOutput('Expired records removed (0 page visits, 0 sign-ins).')
            ->assertSuccessful();
    }

    public function test_the_first_successful_login_triggers_cleanup_once_per_calendar_day(): void
    {
        config(['cache.default' => 'database']);
        $this->travelTo(Carbon::parse('2026-12-14 08:00:00'));
        $staff = User::factory()->create(['password' => 'staff-password'])->assignRole('registrar');
        $student = Student::factory()->create();
        $student->forceFill(['portal_password' => 'student-password'])->save();

        $visit = ['auditable_id' => $staff->id, 'auditable_type' => User::class, 'event' => AccountActivity::PAGE_OPENED];
        $expired = Audit::query()->create([...$visit, 'created_at' => now()->subDays(91)]);
        $atCutoff = Audit::query()->create([...$visit, 'created_at' => now()->subDays(90)]);
        $gradeAudit = Audit::query()->create(['auditable_id' => 1, 'auditable_type' => GradeSheet::class, 'event' => 'updated', 'created_at' => now()->subYears(2)]);
        $credentials = ['username' => $student->student_no, 'password' => 'student-password'];

        $this->post(route('student-portal.authenticate'), [...$credentials, 'password' => 'wrong-password'])->assertSessionHasErrors('username');
        $this->assertDatabaseHas('audits', ['id' => $expired->id]);

        $this->post(route('student-portal.authenticate'), $credentials)->assertRedirect(route('student-portal.home'));
        $this->assertDatabaseMissing('audits', ['id' => $expired->id]);
        $this->assertDatabaseHas('audits', ['id' => $atCutoff->id]);
        $this->post(route('student-portal.logout'))->assertRedirect(route('student-portal.login'));

        $this->travel(2)->hours();
        $this->post(route('student-portal.authenticate'), $credentials)->assertRedirect(route('student-portal.home'));
        $this->assertDatabaseHas('audits', ['id' => $atCutoff->id]);
        $this->post(route('student-portal.logout'))->assertRedirect(route('student-portal.login'));

        $this->travel(1)->day();
        Auth::shouldUse('web');
        Filament::setCurrentPanel('admin');
        Livewire::test(Login::class)->fillForm(['username' => $staff->username, 'password' => 'staff-password'])
            ->call('authenticate')->assertHasNoFormErrors()->assertRedirect('/admin');
        $this->assertAuthenticatedAs($staff, 'web');
        $this->assertDatabaseHas('audits', ['id' => $atCutoff->id]);

        defer()->invoke();
        $this->assertDatabaseMissing('audits', ['id' => $atCutoff->id]);
        $this->assertDatabaseHas('audits', ['id' => $gradeAudit->id]);
    }
}
