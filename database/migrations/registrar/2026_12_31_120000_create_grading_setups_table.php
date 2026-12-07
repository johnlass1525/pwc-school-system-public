<?php

use App\Modules\Registrar\Enums\Department;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grading setup per school year and department: grading periods with weights, passing grade, lowest grade, how
 * college grades are entered (percentage converted to 1.00-5.00, or the point grade) and the conversion table.
 * Existing school years get the school's defaults from config/grading.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_setups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained()->cascadeOnDelete();
            $table->string('department', 20);
            $table->json('periods'); // [{key, label, weight}]
            $table->string('entry', 20)->default('percentage'); // percentage | points (college)
            $table->decimal('passing', 5, 2)->nullable(); // percentage departments
            $table->decimal('lowest', 5, 2)->nullable(); // lowest percentage that can be recorded
            $table->json('conversion')->nullable(); // college: [{min, grade}], highest first
            $table->timestamps();
            $table->unique(['school_year_id', 'department']);
        });

        Schema::table('enrollment_subjects', function (Blueprint $table) {
            // College, percentage entry: the final percentage the final grade was converted from.
            $table->decimal('final_percentage', 5, 2)->nullable()->after('final_grade');
        });

        $now = now();
        foreach (DB::table('school_years')->pluck('id') as $yearId) {
            foreach (Department::cases() as $department) {
                $config = config("grading.departments.{$department->value}");
                $points = $config['scale'] === 'points';
                DB::table('grading_setups')->insert([
                    'school_year_id' => $yearId,
                    'department' => $department->value,
                    'periods' => json_encode(collect($config['periods'])
                        ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'weight' => 1])->values()->all()),
                    'entry' => $points ? ($config['entry'] ?? 'percentage') : 'percentage',
                    'passing' => $points ? null : $config['passing'],
                    'lowest' => config('grading.percentage_min'),
                    'conversion' => $points ? json_encode(collect(config('grading.conversion'))
                        ->map(fn ($grade, $min) => ['min' => (float) $min, 'grade' => (float) $grade])->values()->all()) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('enrollment_subjects', fn (Blueprint $table) => $table->dropColumn('final_percentage'));
        Schema::dropIfExists('grading_setups');
    }
};
