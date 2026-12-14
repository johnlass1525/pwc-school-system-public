<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Books of accounts: the chart of accounts and the general journal (entries with debit / credit lines). Entries are
 * posted automatically from assessments, official receipts and fee adjustments (BooksPostingService), or encoded
 * on the General Journal. Loads a default school chart of accounts; the accounts the system posts to are tied by
 * system_key, so their code and name can be changed.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: string, 2: string, 3: ?string, 4: bool}> code, name, type, system key, contra */
    public const ACCOUNTS = [
        ['1010', 'Cash on Hand', 'asset', 'cash_on_hand', false],
        ['1015', 'Checks on Hand', 'asset', 'checks_on_hand', false],
        ['1020', 'Cash in Bank', 'asset', 'cash_in_bank', false],
        ['1110', 'Accounts Receivable - Students', 'asset', 'ar_students', false],
        ['1190', 'Allowance for Doubtful Accounts', 'asset', null, true],
        ['1200', 'Prepaid Expenses', 'asset', null, false],
        ['1300', 'Inventories (Books, Uniforms, Supplies)', 'asset', null, false],
        ['1500', 'Property and Equipment', 'asset', null, false],
        ['1590', 'Accumulated Depreciation', 'asset', null, true],
        ['2010', 'Accounts Payable', 'liability', null, false],
        ['2020', 'Accrued Expenses', 'liability', null, false],
        ['2100', 'SSS / PhilHealth / Pag-IBIG Payable', 'liability', null, false],
        ['2110', 'Withholding Tax Payable', 'liability', null, false],
        ['2200', 'Student Deposits', 'liability', null, false],
        ['2300', 'Loans Payable', 'liability', null, false],
        ['3010', 'Capital / Fund Balance', 'equity', null, false],
        ['3020', 'Retained Earnings', 'equity', 'retained_earnings', false],
        ['4010', 'Tuition Fees', 'revenue', 'tuition_revenue', false],
        ['4020', 'Miscellaneous Fees', 'revenue', 'misc_revenue', false],
        ['4030', 'Other Charges and Laboratory Fees', 'revenue', 'other_charges_revenue', false],
        ['4040', 'Other School Fees and Sales', 'revenue', 'other_school_fees_revenue', false],
        ['4050', 'School Facilities and Other Assessed Fees', 'revenue', 'other_fees_revenue', false],
        ['4060', 'Other Income (Added Charges)', 'revenue', 'other_income', false],
        ['4110', 'Tuition Discounts (Payment Scheme)', 'revenue', 'tuition_discounts', true],
        ['4120', 'Discounts Granted', 'revenue', 'discounts_granted', true],
        ['4130', 'Scholarships Granted', 'revenue', 'scholarships_granted', true],
        ['5010', 'Salaries and Wages', 'expense', null, false],
        ['5020', 'Employee Benefits', 'expense', null, false],
        ['5030', 'SSS / PhilHealth / Pag-IBIG Contributions', 'expense', null, false],
        ['5100', 'Utilities', 'expense', null, false],
        ['5110', 'Office and School Supplies', 'expense', null, false],
        ['5120', 'Repairs and Maintenance', 'expense', null, false],
        ['5130', 'Depreciation Expense', 'expense', null, false],
        ['5140', 'Bad Debts Expense', 'expense', null, false],
        ['5190', 'Miscellaneous Expense', 'expense', null, false],
    ];

    public function up(): void
    {
        Schema::create('chart_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->boolean('is_contra')->default(false);
            $table->foreignId('parent_id')->nullable()->constrained('chart_accounts')->nullOnDelete();
            $table->string('system_key', 40)->nullable()->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['type', 'code']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_no', 20)->unique();
            $table->date('entry_date');
            $table->string('description', 255);
            $table->string('kind', 20); // auto, manual, reversal
            $table->string('source_type', 40)->nullable(); // assessment, payment, fee_adjustment
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('reference', 60)->nullable(); // OR no., enrollment, voucher no.
            $table->foreignId('reverses_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->decimal('total', 12, 2);
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['source_type', 'source_id']);
            $table->index('entry_date');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chart_account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('memo', 255)->nullable();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['chart_account_id', 'journal_entry_id']);
        });

        $now = now();
        DB::table('chart_accounts')->insert(array_map(fn (array $a) => [
            'code' => $a[0], 'name' => $a[1], 'type' => $a[2], 'system_key' => $a[3], 'is_contra' => $a[4],
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], self::ACCOUNTS));
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('chart_accounts');
    }
};
