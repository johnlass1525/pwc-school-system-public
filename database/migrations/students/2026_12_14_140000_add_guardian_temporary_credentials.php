<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->boolean('portal_requires_setup')->default(false);
            $table->unsignedSmallInteger('portal_failed_attempts')->default(0);
        });

        DB::table('guardians')->where('portal_enabled', false)->whereNull('portal_password')
            ->whereNotNull('portal_setup_token_hash')->update(['portal_requires_setup' => true]);
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $table): void {
            $table->dropColumn(['portal_requires_setup', 'portal_failed_attempts']);
        });
    }
};
