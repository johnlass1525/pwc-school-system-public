<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Pre-Nursery grade level (preschool, before Nursery), as in the old system's basic ed tuition list. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('grade_levels')->where('code', 'PN')->exists() || ! DB::table('grade_levels')->exists()) {
            return;
        }

        DB::table('grade_levels')->insert([
            'code' => 'PN', 'name' => 'Pre-Nursery', 'department' => 'preschool', 'sort_order' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('grade_levels')->where('code', 'PN')->delete();
    }
};
