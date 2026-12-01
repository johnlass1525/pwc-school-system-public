<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms as kept by the school: building + floor + room no., type of room (classroom, AVR,
 * computer laboratory, office ...), last inspection, remarks, whether the room is used for
 * subject assignment and checked for schedule conflicts, and capacity for regular / irregular / total.
 * Room numbers repeat across buildings, so the room no. is unique per building.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('floor', 30)->nullable()->after('building');
            $table->date('last_inspected_on')->nullable()->after('floor');
            $table->string('remarks')->nullable()->after('type');
            $table->boolean('for_subject_assignment')->default(true)->after('remarks');
            $table->boolean('check_conflict')->default(true)->after('for_subject_assignment');
            $table->unsignedSmallInteger('capacity_regular')->nullable()->after('capacity');
            $table->unsignedSmallInteger('capacity_irregular')->nullable()->after('capacity_regular');
        });

        Schema::table('rooms', function (Blueprint $table) {
            $table->string('type', 30)->default('classroom')->change();
            $table->dropUnique(['code']);
            $table->unique(['building', 'code']);
        });

        // Old lec / lab types become room types.
        DB::table('rooms')->where('type', 'lec')->update(['type' => 'classroom']);
        DB::table('rooms')->where('type', 'lab')->update(['type' => 'laboratory']);
    }

    public function down(): void
    {
        DB::table('rooms')->where('type', 'laboratory')->update(['type' => 'lab']);
        DB::table('rooms')->where('type', '!=', 'lab')->update(['type' => 'lec']);

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropUnique(['building', 'code']);
            $table->unique('code');
            $table->string('type', 10)->default('lec')->change();
            $table->dropColumn(['floor', 'last_inspected_on', 'remarks', 'for_subject_assignment', 'check_conflict', 'capacity_regular', 'capacity_irregular']);
        });
    }
};
