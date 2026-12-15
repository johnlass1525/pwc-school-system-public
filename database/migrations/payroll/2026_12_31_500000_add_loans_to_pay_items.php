<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loans as pay item deductions: the loan amount (deducted per cut-off until paid), a pause switch, and cut-offs
 * skipped for an item (payroll_pay_item_skips).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_pay_items', function (Blueprint $table) {
            $table->decimal('loan_amount', 12, 2)->nullable()->after('amount');
            $table->boolean('paused')->default(false)->after('ends_on');
        });
        Schema::create('payroll_pay_item_skips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_item_id')->constrained('payroll_pay_items')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedTinyInteger('cutoff');
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['pay_item_id', 'period_year', 'period_month', 'cutoff'], 'pay_item_skips_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_pay_item_skips');
        Schema::table('payroll_pay_items', function (Blueprint $table) {
            $table->dropColumn(['loan_amount', 'paused']);
        });
    }
};
