<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 13th month pay (PD 851): payroll runs get a type (regular / thirteenth_month; a 13th month run is cut-off 0 for the
 * whole year), and its expense goes to 5020 Employee Benefits (system key thirteenth_month_expense).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('type', 20)->default('regular')->after('id');
        });

        if (Schema::hasTable('chart_accounts') && ! DB::table('chart_accounts')->where('system_key', 'thirteenth_month_expense')->exists()) {
            $byCode = DB::table('chart_accounts')->where('code', '5020')->first();
            if ($byCode && $byCode->system_key === null) {
                DB::table('chart_accounts')->where('id', $byCode->id)->update(['system_key' => 'thirteenth_month_expense', 'updated_at' => now()]);
            } elseif (! $byCode) {
                DB::table('chart_accounts')->insert(['code' => '5020', 'name' => 'Employee Benefits', 'type' => 'expense', 'system_key' => 'thirteenth_month_expense',
                    'is_contra' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
