<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Message System like the old system: a message is for one student or employee (User ID), shown on the pages it
 * targets (On Logon, Advising, Grade Releasing, Residency Status, ...). Admission documents submitted are posted as a
 * "Submitted: ..." message (source admission_documents); existing entrance data gets one now.
 */
return new class extends Migration
{
    private const DOCUMENT_TARGETS = ['advising', 'grade_releasing', 'residency_status', 'on_logon'];

    public function up(): void
    {
        Schema::table('registrar_messages', function (Blueprint $table) {
            $table->foreignId('student_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->after('student_id')->constrained()->cascadeOnDelete();
            $table->json('targets')->nullable()->after('body');
            $table->string('source', 30)->nullable()->after('targets');
            $table->string('title')->nullable()->change();
        });

        $now = now();
        DB::table('student_entrance_data')->whereNull('deleted_at')->whereNotNull('documents_presented')->orderBy('id')
            ->each(function (object $row) use ($now) {
                $documents = array_values(array_filter((array) json_decode((string) $row->documents_presented, true)));
                if ($documents === []) {
                    return;
                }
                $date = $row->admission_date ? Carbon::parse($row->admission_date) : $now;
                DB::table('registrar_messages')->insert([
                    'student_id' => $row->student_id,
                    'body' => 'Submitted: '.implode(', ', $documents).' ('.$date->format('n/j/Y').')',
                    'targets' => json_encode(self::DOCUMENT_TARGETS),
                    'source' => 'admission_documents',
                    'starts_on' => $date->toDateString(),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        DB::table('registrar_messages')->where('source', 'admission_documents')->delete();
        Schema::table('registrar_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_id');
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn(['targets', 'source']);
        });
    }
};
