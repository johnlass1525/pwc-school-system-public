<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Senior High curricula are Private or Public (not Regular / Evening): existing ones become Private. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('curricula')
            ->whereIn('program_id', DB::table('programs')->where('department', 'senior_high')->pluck('id'))
            ->whereIn('class_schedule', ['regular', 'evening'])
            ->update(['class_schedule' => 'private', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('curricula')
            ->whereIn('program_id', DB::table('programs')->where('department', 'senior_high')->pluck('id'))
            ->where('class_schedule', 'private')
            ->update(['class_schedule' => 'regular']);
    }
};
