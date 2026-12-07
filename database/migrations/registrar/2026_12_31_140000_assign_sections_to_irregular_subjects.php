<?php

use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use Illuminate\Database\Migrations\Migration;

/**
 * Irregular (non-block) enrollments made before 2026-12-07 saved their subjects without a section, so the assessment
 * and Certification of Registration showed "No section" instead of the schedule and section/room. Give each such
 * subject the section that schedules it (ChangeOfSubjectsService::assignSections). Data only; nothing to undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Enrollment::query()
            ->whereNull('section_id')
            ->whereHas('subjects', fn ($q) => $q->whereNull('section_id'))
            ->with(['gradeLevel', 'curriculum'])
            ->each(fn (Enrollment $enrollment) => app(ChangeOfSubjectsService::class)->assignSections($enrollment));
    }

    public function down(): void
    {
        // The sections given are kept: they are where the subjects are scheduled.
    }
};
