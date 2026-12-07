<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('students')->where('portal_setup_requires_approval', true)->update(['portal_setup_code_hash' => null]);

        Schema::table('students', function (Blueprint $table): void {
            $table->dropColumn('portal_setup_requires_approval');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table): void {
            $table->boolean('portal_setup_requires_approval')->default(false);
        });
    }
};
