<?php

namespace Tests\Feature;

use App\Filament\Widgets\EnrollmentByDepartmentChart;
use App\Filament\Widgets\EnrollmentTrendChart;
use App\Filament\Widgets\HrStatsWidget;
use App\Filament\Widgets\PendingLeaveWidget;
use App\Filament\Widgets\RecentEnrollmentsWidget;
use App\Filament\Widgets\RegistrarStatsWidget;
use App\Filament\Widgets\WelcomeWidget;
use App\Models\User;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Students\Models\Student;
use App\Services\DashboardService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Registrar\RegistrarTestCase;

class DashboardTest extends RegistrarTestCase
{
    public function test_counts_cover_the_current_school_year(): void
    {
        $bsit = $this->program('BSIT', Department::College);
        $this->curriculum($this->level('COL1'), TermType::FirstSemester, ['ITCC 001'], $bsit);
        $enroll = app(EnrollmentService::class);
        $enroll->enroll(Student::factory()->create(), $this->fullYear, $this->level('G1'));
        $enroll->enroll(Student::factory()->create(), $this->fullYear, $this->level('G2'));
        $enroll->enroll(Student::factory()->create(), $this->firstSem, $this->level('COL1'), $bsit);

        $service = app(DashboardService::class);
        $this->assertSame($this->firstSem->id, $service->currentTerm()->id);
        $this->assertSame(3, $service->registrarCounts()['enrolled']);
        $this->assertSame(3, $service->registrarCounts()['active_students']);

        $byDept = $service->enrolledByDepartment();
        $this->assertSame(2, $byDept[Department::Elementary->getLabel()]);
        $this->assertSame(1, $byDept[Department::College->getLabel()]);
        $this->assertSame(3, array_sum($service->enrollmentsPerMonth()));
        $this->assertSame(3, array_sum($service->enrollmentsLast7Days()));
        $this->assertSame('Good morning', $service->greeting(Carbon::parse('2026-11-27 08:00')));
        $this->assertSame('Good evening', $service->greeting(Carbon::parse('2026-11-27 19:00')));
    }

    public function test_super_admin_sees_general_dashboard_widgets(): void
    {
        $this->actingAs(tap(User::factory()->create(['name' => 'Ana Cruz']))->assignRole('super_admin'));

        $this->get('/admin')->assertOk()
            ->assertSee('Good')->assertSee('Ana')
            ->assertSee('Enroll student')->assertSee('User accounts');

        foreach ([RegistrarStatsWidget::class, EnrollmentByDepartmentChart::class, EnrollmentTrendChart::class, RecentEnrollmentsWidget::class, HrStatsWidget::class] as $widget) {
            $this->assertTrue($widget::canView(), $widget);
            Livewire::test($widget)->assertOk();
        }
        $this->assertFalse(PendingLeaveWidget::canView());
    }

    public function test_widgets_and_shortcuts_follow_page_access(): void
    {
        $admin = tap(User::factory()->create())->assignRole('super_admin');
        $dexter = User::factory()->create();
        app(AccountService::class)->update($admin, $dexter, ['username' => $dexter->username, 'name' => $dexter->name], [], null, ['registrar.enrollments', 'registrar.class_programs']);
        $this->actingAs($dexter->fresh());

        $this->assertTrue(RegistrarStatsWidget::canView());
        $this->assertTrue(RecentEnrollmentsWidget::canView());
        $this->assertFalse(HrStatsWidget::canView());
        $this->assertFalse(PendingLeaveWidget::canView());

        $labels = collect((new WelcomeWidget)->actions())->pluck('label')->all();
        $this->assertSame(['Enroll student', 'Class programs'], $labels);

        $this->get('/admin')->assertOk()->assertDontSee('Staff today')->assertDontSee('New employee');
    }

    public function test_hr_officer_without_an_approver_position_sees_the_staff_summary(): void
    {
        $this->actingAs($this->userWithRole('hr_officer'));

        $this->assertTrue(HrStatsWidget::canView());
        $this->assertFalse(PendingLeaveWidget::canView());
        $this->assertFalse(RegistrarStatsWidget::canView());
        $this->assertFalse(EnrollmentTrendChart::canView());
        $this->get('/admin')->assertOk();
    }
}
