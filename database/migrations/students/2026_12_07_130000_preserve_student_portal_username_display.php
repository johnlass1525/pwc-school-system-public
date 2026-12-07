<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('portal_username', 80)->nullable()->change();
            $table->string('portal_username_display', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->string('portal_username', 40)->nullable()->change();
            $table->dropColumn('portal_username_display');
        });
    }
};
