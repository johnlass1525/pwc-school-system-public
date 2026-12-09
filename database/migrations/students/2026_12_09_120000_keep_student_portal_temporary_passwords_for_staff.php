<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('students')->where('portal_requires_setup', true)->whereNull('portal_setup_code_hash')
            ->where('portal_temporary_password_expires_at', '<=', now())->update(['portal_password' => null]);

        Schema::table('students', function (Blueprint $table): void {
            $table->text('portal_temporary_password')->nullable();
            $table->dropColumn('portal_temporary_password_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->dateTime('portal_temporary_password_expires_at')->nullable();
        });

        DB::table('students')->whereNotNull('portal_temporary_password')
            ->update(['portal_temporary_password_expires_at' => now()->addHour()]);

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('portal_temporary_password');
        });
    }
};
