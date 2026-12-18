<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_duty_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('personnel_id')->nullable()->constrained('security_maintenance_personnel')->restrictOnDelete();
            $table->string('legacy_key')->nullable()->unique();
            $table->string('name', 100);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->date('effective_from')->nullable();
            $table->date('effective_through')->nullable();
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->boolean('graveyard')->default(false);
            $table->boolean('is_active')->default(true);
            $table->decimal('monthly_rate', 12, 2)->nullable();
            $table->decimal('daily_rate', 12, 2)->nullable();
            $table->decimal('hourly_rate', 12, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['personnel_id', 'effective_from'], 'security_duty_person_date_unique');
        });

        Schema::create('security_duty_holidays', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->string('name', 200);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('security_punch_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('personnel_id')->constrained('security_maintenance_personnel')->restrictOnDelete();
            $table->string('source', 8)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->dateTime('punched_at');
            $table->string('direction', 3);
            $table->string('reason', 500);
            $table->boolean('is_void')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'source_id']);
            $table->index(['personnel_id', 'punched_at']);
        });

        Schema::create('security_overtime_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('personnel_id')->constrained('security_maintenance_personnel')->restrictOnDelete();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->string('time_in_key', 40);
            $table->string('time_out_key', 40);
            $table->dateTime('time_in');
            $table->dateTime('time_out');
            $table->unsignedSmallInteger('regular_minutes');
            $table->unsignedSmallInteger('overtime_minutes');
            $table->decimal('hourly_rate', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->string('status', 12)->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('legacy_approver')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['time_in_key', 'time_out_key'], 'security_overtime_punch_pair_unique');
            $table->index(['personnel_id', 'time_in']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_overtime_approvals');
        Schema::dropIfExists('security_punch_adjustments');
        Schema::dropIfExists('security_duty_holidays');
        Schema::dropIfExists('security_duty_schedules');
    }
};
