<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_branding', function (Blueprint $table): void {
            $table->id();
            $table->string('system_name', 100);
            $table->string('primary_color', 7)->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });

        Permission::findOrCreate('accounts.branding', 'web');
        Permission::findOrCreate('page.accounts.branding', 'web');
    }

    public function down(): void
    {
        Schema::dropIfExists('system_branding');
    }
};
