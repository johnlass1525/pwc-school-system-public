<?php

use App\Modules\Accounts\Support\PageAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Registrar > Graduates: one row per student per course (curriculum) completed, with the graduation date, honors and
 * the CHED Special Order number. Its pages are opened by whoever opens Issued documents.
 */
return new class extends Migration
{
    /** @var array<string, string> new page => the page whose roles also get it */
    private const PAGES = [
        'registrar.graduates_management' => 'page.registrar.issued_documents',
        'registrar.graduation_candidates' => 'page.registrar.issued_documents',
        'registrar.graduate_records' => 'page.registrar.issued_documents',
    ];

    public function up(): void
    {
        Schema::create('graduations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula');
            $table->foreignId('term_id')->nullable()->constrained();
            $table->string('department', 20)->nullable();
            $table->date('graduated_on');
            $table->string('honor', 30)->nullable();
            $table->string('special_order_no', 60)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['graduated_on']);
        });

        if (! Schema::hasTable('permissions')) {
            return;
        }
        foreach (self::PAGES as $page => $like) {
            $permission = Permission::findOrCreate(PageAccess::permission($page), 'web');
            Role::query()->where('guard_name', 'web')->whereHas('permissions', fn ($q) => $q->where('name', $like))->get()
                ->each(fn (Role $role) => $role->givePermissionTo($permission));
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('graduations');
    }
};
