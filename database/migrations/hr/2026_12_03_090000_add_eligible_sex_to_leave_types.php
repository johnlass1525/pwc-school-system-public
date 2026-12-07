<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->string('eligible_sex', 6)->nullable();
        });

        foreach (['ML' => ['female', 'maternity'], 'PL' => ['male', 'paternity']] as $code => [$sex, $name]) {
            DB::table('leave_types')->whereRaw('UPPER(code) = ?', [$code])->update(['eligible_sex' => $sex]);
            DB::table('leave_types')->whereNull('eligible_sex')->whereRaw('LOWER(TRIM(name)) IN (?, ?)', [$name, $name.' leave'])
                ->update(['eligible_sex' => $sex]);
        }
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn('eligible_sex');
        });
    }
};
