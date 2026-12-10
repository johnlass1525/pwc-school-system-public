<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subject Maintenance, like the old system's page: Gender specific (a subject for male or female students only; null
 * = not applicable) and Encoded by (the user who added the subject).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('gender', 10)->nullable()->after('max_students');
            $table->foreignId('encoded_by')->nullable()->after('gender')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('encoded_by');
            $table->dropColumn('gender');
        });
    }
};
