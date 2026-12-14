<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll Setup: effective-dated rate tables (SSS, PhilHealth, Pag-IBIG, withholding tax, general), each a version
 * with the date it takes effect. Starts with the rates that were in config/payroll.php.
 */
return new class extends Migration
{
    /** kind => effective from of the starting rates */
    private const STARTS = [
        'sss' => '2025-01-01',
        'philhealth' => '2024-01-01',
        'pagibig' => '2024-02-01',
        'tax' => '2023-01-01',
        'general' => '2023-01-01',
    ];

    public function up(): void
    {
        Schema::create('payroll_rates', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->date('effective_from');
            $table->json('settings');
            $table->string('remarks', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['kind', 'effective_from']);
        });

        $config = config('payroll');
        $settings = [
            'sss' => $config['sss'],
            'philhealth' => $config['philhealth'],
            'pagibig' => $config['pagibig'],
            'tax' => ['brackets' => array_map(fn (array $r) => ['over' => $r[0], 'base' => $r[1], 'rate' => $r[2]], $config['tax_semi_monthly'])],
            'general' => ['contributions_on' => $config['contributions_on'], 'contributions_min_compensation' => $config['contributions_min_compensation'] ?? 0,
                'working_days_per_year' => $config['working_days_per_year'], 'hours_per_day' => $config['hours_per_day']],
        ];
        foreach (self::STARTS as $kind => $from) {
            DB::table('payroll_rates')->insert([
                'kind' => $kind, 'effective_from' => $from, 'settings' => json_encode($settings[$kind]),
                'remarks' => 'Starting rates', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_rates');
    }
};
