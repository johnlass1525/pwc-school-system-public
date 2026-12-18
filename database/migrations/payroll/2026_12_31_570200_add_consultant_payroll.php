<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consultant payroll: a regular payroll run is for employees or for consultants (contracts with status consultant),
 * one of each per cut-off; consultants' pay goes to 5040 Professional Fees (system key consultant_fees_expense).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('payees', 20)->default('employees')->after('type');
        });

        if (Schema::hasTable('chart_accounts') && ! DB::table('chart_accounts')->where('system_key', 'consultant_fees_expense')->exists()) {
            $byCode = DB::table('chart_accounts')->where('code', '5040')->first();
            if ($byCode && $byCode->system_key === null) {
                DB::table('chart_accounts')->where('id', $byCode->id)->update(['system_key' => 'consultant_fees_expense', 'updated_at' => now()]);
            } elseif (! $byCode) {
                DB::table('chart_accounts')->insert(['code' => '5040', 'name' => 'Professional Fees', 'type' => 'expense', 'system_key' => 'consultant_fees_expense',
                    'is_contra' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('payees');
        });
    }
};
