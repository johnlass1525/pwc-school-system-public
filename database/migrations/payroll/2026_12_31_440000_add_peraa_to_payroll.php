<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PERAA (Private Education Retirement Annuity Association) retirement premiums: employee and employer shares on payroll
 * lines, the PERAA Premiums Payable account, and the starting Payroll Setup rates (employer 4% of basic monthly
 * salary, PERAA's minimum; employee share optional, 0%).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->decimal('peraa_ee', 12, 2)->default(0)->after('pagibig_er');
            $table->decimal('peraa_er', 12, 2)->default(0)->after('peraa_ee');
        });

        if (Schema::hasTable('chart_accounts') && ! DB::table('chart_accounts')->where('system_key', 'peraa_payable')->exists()) {
            $byCode = DB::table('chart_accounts')->where('code', '2120')->first();
            if ($byCode && $byCode->system_key === null) {
                DB::table('chart_accounts')->where('id', $byCode->id)->update(['system_key' => 'peraa_payable', 'updated_at' => now()]);
            } elseif (! $byCode) {
                DB::table('chart_accounts')->insert(['code' => '2120', 'name' => 'PERAA Premiums Payable', 'type' => 'liability', 'system_key' => 'peraa_payable',
                    'is_contra' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (! DB::table('payroll_rates')->where('kind', 'peraa')->exists()) {
            DB::table('payroll_rates')->insert([
                'kind' => 'peraa', 'effective_from' => '2023-01-01', 'settings' => json_encode(config('payroll.peraa')),
                'remarks' => 'Starting rates (PERAA minimum employer share)', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('payroll_rates')->where('kind', 'peraa')->delete();
        Schema::table('payroll_lines', function (Blueprint $table) {
            $table->dropColumn(['peraa_ee', 'peraa_er']);
        });
    }
};
