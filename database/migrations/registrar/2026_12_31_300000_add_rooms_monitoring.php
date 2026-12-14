<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Enrollment > Rooms Monitoring: room reservations for activities, and the page permissions of the dropdown's new
 * pages (Assignments, View Room Schedule, Room Listings, Reserve Room), opened by whoever opens room Maintenance.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const PAGES = ['registrar.room_assignments', 'registrar.room_schedule', 'registrar.room_listings', 'registrar.room_reservations'];

    public function up(): void
    {
        Schema::create('room_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained();
            $table->date('reserved_on');
            $table->time('time_from');
            $table->time('time_to');
            $table->string('activity');
            $table->string('requested_by')->nullable();
            $table->string('remarks')->nullable();
            $table->string('status', 20)->default('reserved');
            $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['room_id', 'reserved_on']);
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        $roles = Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', 'page.registrar.rooms'))->get();
        foreach (self::PAGES as $page) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            $roles->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('room_reservations');
    }
};
