<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learner information for the DepEd school forms: SF1 (mother tongue, IP / ethnic group, religion, address parts)
 * and SF10 (birthplace and the previous school: DepEd school ID, address, general average, completion date).
 * Senior High subjects get their SF10 type (Core, Applied, Specialized, Elective).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('birthplace', 150)->nullable()->after('birthdate');
            $table->string('mother_tongue', 60)->nullable()->after('nationality');
            $table->string('ethnic_group', 60)->nullable()->after('mother_tongue');
            $table->string('religion', 60)->nullable()->after('ethnic_group');
            $table->string('house_street', 150)->nullable()->after('address');
            $table->string('barangay', 100)->nullable()->after('house_street');
            $table->string('city', 100)->nullable()->after('barangay');
            $table->string('province', 100)->nullable()->after('city');
            $table->string('last_school_deped_id', 20)->nullable()->after('last_school_year');
            $table->string('last_school_address', 255)->nullable()->after('last_school_deped_id');
            $table->decimal('last_school_average', 5, 2)->nullable()->after('last_school_address');
            $table->date('last_school_completed_on')->nullable()->after('last_school_average');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->string('shs_type', 20)->nullable()->after('subject_group');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('shs_type'));
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn([
            'birthplace', 'mother_tongue', 'ethnic_group', 'religion', 'house_street', 'barangay', 'city', 'province',
            'last_school_deped_id', 'last_school_address', 'last_school_average', 'last_school_completed_on',
        ]));
    }
};
