<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrollment flow: a downpayment or a promissory note (PN) comes before enrollment.
 * - payment_lines.term_id + kind (downpayment, account, other) so a downpayment can be paid
 *   for a term before the student is enrolled; it is linked to the enrollment when enrolled.
 * - payment_schemes.downpayment: the fixed amount due upon enrollment.
 * - fee_adjustments.percent: grants given as a percent of the tuition (e.g. 100% tuition privilege).
 * - promissory_notes: allows enrolling without the downpayment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_lines', function (Blueprint $table) {
            $table->foreignId('term_id')->nullable()->after('enrollment_id')->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('account')->after('term_id');
        });

        Schema::table('payment_schemes', function (Blueprint $table) {
            $table->decimal('downpayment', 12, 2)->default(0)->after('tuition_discount_percent');
        });

        Schema::table('fee_adjustments', function (Blueprint $table) {
            $table->decimal('percent', 7, 4)->nullable()->after('amount');
        });

        Schema::create('promissory_notes', function (Blueprint $table) {
            $table->id();
            $table->string('pn_no', 30)->unique();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('promised_on');
            $table->string('reason');
            $table->string('approved_by');
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['student_id', 'term_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promissory_notes');

        Schema::table('fee_adjustments', function (Blueprint $table) {
            $table->dropColumn('percent');
        });

        Schema::table('payment_schemes', function (Blueprint $table) {
            $table->dropColumn('downpayment');
        });

        Schema::table('payment_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('term_id');
            $table->dropColumn('kind');
        });
    }
};
