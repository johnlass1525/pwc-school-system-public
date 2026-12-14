<?php

use App\Modules\Accounts\Enums\ApplicationFixScreen;
use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (ApplicationFixScreen::cases() as $screen) {
            Permission::findOrCreate(PageAccess::permission($screen->permissionKey()), 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Retain grants made by administrators.
    }
};
