<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_official_business_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->text('purpose');
            $table->string('destination');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_partial_day')->default(false);
            $table->time('departure_time')->nullable();
            $table->time('arrival_time')->nullable();
            $table->text('comments')->nullable();
            $table->boolean('logout_verified')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'starts_on'], 'employee_ob_entries_by_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_official_business_entries');
    }
};
