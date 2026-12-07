<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Filament\Pages\LoginActivity;
use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Accounts\Services\AccountActivity;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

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
}
