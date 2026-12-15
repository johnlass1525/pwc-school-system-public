<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Overtime pay: approved overtime entries (employee, date, hours), paid only to employees with overtime pay turned on
 * (employees.overtime_pay) and in runs that pay overtime (payroll_runs.overtime_pay).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_overtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('hours', 5, 2);
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['work_date', 'employee_id']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('overtime_pay')->default(false)->after('no_dtr_deductions');
        });
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->boolean('overtime_pay')->default(true)->after('dtr_deductions');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('overtime_pay');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('overtime_pay');
        });
        Schema::dropIfExists('payroll_overtimes');
    }
};
