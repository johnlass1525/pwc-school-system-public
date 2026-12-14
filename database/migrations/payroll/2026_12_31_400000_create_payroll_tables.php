<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll: recurring pay items per employee, semi-monthly payroll runs and their lines (one per employee). Also gives
 * the payroll accounts of the chart of accounts their system keys (and adds Salaries Payable and Other Payroll
 * Deductions Payable), so posting a run can find them.
 */
return new class extends Migration
{
    /** code, name, type, system key */
    private const ACCOUNTS = [
        ['2030', 'Salaries Payable', 'liability', 'salaries_payable'],
        ['2040', 'Other Payroll Deductions Payable', 'liability', 'payroll_deductions_payable'],
        ['2100', 'SSS / PhilHealth / Pag-IBIG Payable', 'liability', 'contributions_payable'],
        ['2110', 'Withholding Tax Payable', 'liability', 'withholding_tax_payable'],
        ['5010', 'Salaries and Wages', 'expense', 'salaries_expense'],
        ['5030', 'SSS / PhilHealth / Pag-IBIG Contributions', 'expense', 'contributions_expense'],
    ];

    public function up(): void
    {
        Schema::create('payroll_pay_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // earning | deduction
            $table->string('name', 150);
            $table->decimal('amount', 12, 2);
            $table->boolean('taxable')->default(true);
            $table->string('cutoff', 10)->default('both'); // both | first | second
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['employee_id', 'kind']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->unsignedTinyInteger('cutoff'); // 1 | 2
            $table->date('period_from');
            $table->date('period_to');
            $table->date('pay_date');
            $table->string('status', 20)->default('draft'); // draft | posted
            $table->string('remarks', 255)->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['period_year', 'period_month', 'cutoff']);
        });

        Schema::create('payroll_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('pay_basis', 20);
            $table->decimal('rate', 12, 2);
            foreach (['basic', 'absence_deduction', 'earnings', 'gross', 'sss_ee', 'sss_er', 'sss_ec', 'philhealth_ee', 'philhealth_er',
                'pagibig_ee', 'pagibig_er', 'withholding_tax', 'other_deductions', 'net'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
            $table->json('details')->nullable();
            $table->json('adjustments')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        if (Schema::hasTable('chart_accounts')) {
            foreach (self::ACCOUNTS as [$code, $name, $type, $key]) {
                if (DB::table('chart_accounts')->where('system_key', $key)->exists()) {
                    continue;
                }
                $byCode = DB::table('chart_accounts')->where('code', $code)->first();
                if ($byCode && $byCode->system_key === null) {
                    DB::table('chart_accounts')->where('id', $byCode->id)->update(['system_key' => $key, 'updated_at' => now()]);
                } elseif (! $byCode) {
                    DB::table('chart_accounts')->insert(['code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $key,
                        'is_contra' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_lines');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_pay_items');
    }
};
