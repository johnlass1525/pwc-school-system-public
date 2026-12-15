<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Advance or full payments of a loan pay item: paid outside payroll (cash, with date and OR / reference) or deducted
 * in a chosen payroll cut-off instead of the usual amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pay_item_id')->constrained('payroll_pay_items')->cascadeOnDelete();
            $table->string('method', 10); // cash | payroll
            $table->boolean('full_balance')->default(false);
            $table->decimal('amount', 12, 2)->nullable(); // cash: amount paid; payroll: amount to deduct (null when full)
            $table->date('paid_on')->nullable();
            $table->string('reference', 100)->nullable();
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->unsignedTinyInteger('period_month')->nullable();
            $table->unsignedTinyInteger('cutoff')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['pay_item_id', 'method']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_loan_payments');
    }
};
