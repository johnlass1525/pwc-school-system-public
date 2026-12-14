<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->string('portal_username', 50)->nullable()->unique();
            $table->string('portal_password')->nullable();
            $table->boolean('portal_enabled')->default(false);
            $table->string('portal_setup_token_hash', 64)->nullable();
            $table->timestamp('portal_setup_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropUnique(['portal_username']);
            $table->dropColumn(['portal_username', 'portal_password', 'portal_enabled', 'portal_setup_token_hash', 'portal_setup_expires_at']);
        });
    }
};
