<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biometric_enrollments', function (Blueprint $table): void {
            $table->text('card_number')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('biometric_enrollments', function (Blueprint $table): void {
            $table->dropColumn('card_number');
        });
    }
};
