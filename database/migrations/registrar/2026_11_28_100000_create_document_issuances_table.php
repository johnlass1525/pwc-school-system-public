<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Log of transcripts and certificates released, with their control numbers.
        Schema::create('document_issuances', function (Blueprint $table) {
            $table->id();
            $table->string('control_no', 30)->nullable()->unique(); // TOR-2026-000001, set right after insert
            $table->string('type', 30)->index();
            $table->foreignId('student_id')->constrained();
            $table->foreignId('enrollment_id')->nullable()->constrained();
            $table->string('purpose')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_issuances');
    }
};
