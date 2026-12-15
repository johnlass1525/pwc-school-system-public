<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Options to leave out the DTR deductions (late, undertime, absences, leave without pay): per employee (full basic pay
 * every cut-off) and per payroll run (nobody in that cut-off).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('no_dtr_deductions')->default(false)->after('bank_account_no');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->boolean('dtr_deductions')->default(true)->after('cutoff');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('no_dtr_deductions');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('dtr_deductions');
        });
    }
};
