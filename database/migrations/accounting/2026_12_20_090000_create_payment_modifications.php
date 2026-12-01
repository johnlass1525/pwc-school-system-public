<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment modification (old system's "Payment modification main page"): corrections to an encoded OR, each with a
 * reason, kept in payment_modifications. payments.schedule = which installment the payment is for (e.g. Prelim).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('schedule', 50)->nullable()->after('remarks');
        });

        Schema::create('payment_modifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation', 30);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('reason');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['payment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_modifications');
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('schedule'));
    }
};
