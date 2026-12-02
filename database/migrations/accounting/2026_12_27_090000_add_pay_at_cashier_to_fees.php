<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Other school fees paid at the cashier when needed (books, uniforms, tours, IDs...), as on the old system's
 * Other School Fees page: listed in the fee setup but never added to an assessment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            $table->boolean('pay_at_cashier')->default(false)->after('is_optional');
        });
    }

    public function down(): void
    {
        Schema::table('fees', function (Blueprint $table) {
            $table->dropColumn('pay_at_cashier');
        });
    }
};
