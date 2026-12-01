<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change of subjects (drop / withdraw / add, also from another course).
 * - enrollment_subjects.section_id: the section a subject is taken in when it isn't the student's own
 *   (irregular students, subjects from another course); empty = the enrollment's section.
 * - dropped_on / drop_reason / hide_on_records: details of a drop; hide_on_records = "Do not record
 *   grade" (left off the TOR, report card and grade sheet).
 * - subject_changes: log of every add / drop / withdraw / removal / restore with the reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->foreignId('section_id')->nullable()->after('subject_id')->constrained()->nullOnDelete();
            $table->date('dropped_on')->nullable()->after('remark');
            $table->string('drop_reason')->nullable()->after('dropped_on');
            $table->boolean('hide_on_records')->default(false)->after('drop_reason');
        });

        Schema::create('subject_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained();
            $table->string('action', 20);           // add | drop | withdraw | remove | restore
            $table->string('remark', 30)->nullable(); // drop: dropped (DRP) | withdrawn (W) | not_recorded
            $table->foreignId('section_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason');
            $table->date('approved_on')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['enrollment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_changes');

        Schema::table('enrollment_subjects', function (Blueprint $table) {
            $table->dropForeign(['section_id']);
            $table->dropColumn(['section_id', 'dropped_on', 'drop_reason', 'hide_on_records']);
        });
    }
};
