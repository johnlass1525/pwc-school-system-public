<?php

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Grade;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\GradingSetupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * College grades are entered as 1.00-5.00 (Senior High and Basic Education stay percentages). College grading setups
 * that took percentages switch to points, and each college period grade encoded as a percentage becomes the point
 * grade its school year's conversion table gave it; the final grades are then recomputed. Changes are audited.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // The conversion each school year used (its own setup, else the latest earlier one, else the defaults).
            $setups = GradingSetup::query()->with('schoolYear')->where('department', Department::College)->get()
                ->sortBy(fn (GradingSetup $s) => $s->schoolYear?->starts_on);
            $default = collect(config('grading.conversion', []))->map(fn ($grade, $min) => ['min' => (float) $min, 'grade' => (float) $grade])->values()->all();
            $conversionFor = function (?int $schoolYearId, $startsOn) use ($setups, $default): array {
                $setup = $setups->firstWhere('school_year_id', $schoolYearId)
                    ?? $setups->filter(fn (GradingSetup $s) => $startsOn && $s->schoolYear?->starts_on < $startsOn)->last();

                return $setup?->entry === GradingSetup::ENTRY_PERCENTAGE && $setup->conversion ? $setup->conversion : $default;
            };

            $grading = app(GradingService::class);
            $lines = collect();
            Grade::query()
                ->where('grade', '>', 5)
                ->whereHas('enrollmentSubject.enrollment.gradeLevel', fn ($q) => $q->where('department', Department::College))
                ->with('enrollmentSubject.enrollment.term.schoolYear')
                ->each(function (Grade $grade) use ($grading, $conversionFor, $lines) {
                    $year = $grade->enrollmentSubject->enrollment->term->schoolYear;
                    $points = $grading->convert(round((float) $grade->grade), $conversionFor($year?->id, $year?->starts_on));
                    $grade->update(['grade' => $points, 'change_reason' => 'College grades are entered as 1.00-5.00 (converted from '.$grade->grade.'%).']);
                    $lines->push($grade->enrollment_subject_id);
                });

            GradingSetup::query()->where('department', Department::College)
                ->update(['entry' => GradingSetup::ENTRY_POINTS, 'conversion' => null]);
            app(GradingSetupService::class)->forget();

            EnrollmentSubject::query()->whereKey($lines->unique()->all())
                ->with(['grades', 'enrollment.gradeLevel', 'enrollment.term'])->get()
                ->each(fn (EnrollmentSubject $line) => $grading->recomputeFinal($line));
        });
    }

    /** The percentages aren't kept (the audit log has them), so this can't be undone. */
    public function down(): void {}
};
