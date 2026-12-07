<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Filament\Pages\SystemColorScheme;
use App\Modules\Accounts\Models\SystemBranding;
use App\Modules\Registrar\Services\DocumentService;
use App\Support\SchoolTheme;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SystemBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    public function test_saved_branding_is_shared_by_the_panel_public_screens_and_printouts(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
        $url = SystemColorScheme::getUrl();
        $this->get($url)->assertOk()->assertSee(['System name', 'System logo', 'Primary color', 'Accent color']);

        Livewire::test(SystemColorScheme::class)
            ->fillForm(['system_name' => 'PWC Campus Portal', 'primary_color' => '#196859', 'accent_color' => '#dda94a'])
            ->set('data.logo_path', [UploadedFile::fake()->image('school.png', 256, 256)])
            ->call('save')->assertHasNoFormErrors()->assertRedirect($url)->assertNotified('System branding saved');

        $branding = SystemBranding::query()->sole();
        $this->assertSame('PWC Campus Portal', $branding->system_name);
        $this->assertStringStartsWith('system-branding/', $branding->logo_path);
        $disk->assertExists($branding->logo_path);
        $this->app->forgetInstance(SchoolTheme::class);
        $primary = Color::generatePalette('#196859')[700];

        foreach (['/admin', route('student-evaluation.login'), route('biometric-kiosk.show')] as $page) {
            $this->get($page)->assertOk()->assertSee('PWC Campus Portal')->assertSee($branding->logo_path)
                ->assertSee('--school-primary-700: '.$primary)->assertSee('--school-accent: #dda94a');
        }

        $school = app(DocumentService::class)->school();
        $this->assertSame($disk->path($branding->logo_path), $school['logo']);
        $this->assertSame(config('school.name'), $school['name']);
        $this->assertSame('PWC Campus Portal', $school['system_name']);

        auth()->logout();
        $this->get('/admin/login')->assertOk()->assertSee('PWC Campus Portal')->assertSee($branding->logo_path)
            ->assertSee('--school-primary-700: '.$primary);
    }

    public function test_branding_requires_access_and_validates_colors_and_logo_paths(): void
    {
        $url = SystemColorScheme::getUrl();
        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create()->assignRole('teacher'));
        $this->get($url)->assertForbidden();

        $this->actingAs(User::factory()->create()->givePermissionTo('accounts.branding', 'page.accounts.branding'));
        $this->get($url)->assertOk()->assertSee('Set System Color Scheme');
        Livewire::test(SystemColorScheme::class)
            ->fillForm(['primary_color' => '#123', 'accent_color' => '#aabbcc'])
            ->call('save')->assertHasFormErrors(['primary_color']);
        Livewire::test(SystemColorScheme::class)
            ->set('data.logo_path', ['employee-photos/portrait.png'])
            ->call('save')->assertHasFormErrors(['logo_path']);
        $this->assertDatabaseCount('system_branding', 0);
    }
}
