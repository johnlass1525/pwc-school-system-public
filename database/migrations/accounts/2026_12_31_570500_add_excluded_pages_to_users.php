<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * User accounts: pages a user's roles open that were unticked for that user (User accounts > Module access), so a
 * role gives its pages by default and each account can leave some out. User decision 2026-12-17.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('excluded_pages')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('excluded_pages');
        });
    }
};
