<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;

/**
 * Faculty > Teaching Load Assignment: the faculty member's assigned classes for the semester (subject, section,
 * units, schedule, room), total units against the maximum, with conforme and approval lines to print and sign.
 */
class TeachingLoadAssignment extends FacultyTermPage
{
    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Teaching Load Assignment';

    protected static ?string $title = 'Teaching load assignment';

    protected static ?string $slug = 'faculty/teaching-load-assignment';

    protected function facultyView(): string
    {
        return 'load-assignment';
    }

    protected function facultyData(Employee $employee, Term $term): array
    {
        $service = app(FacultyLoadService::class);
        $classes = $service->schedules($employee, $term)
            ->groupBy(fn (ClassSchedule $s) => "{$s->subject_id}|{$s->section_id}")
            ->map(fn ($meetings) => [
                'code' => $meetings->first()->subject->code,
                'title' => $meetings->first()->subject->name,
                'section' => $meetings->first()->section->name,
                'units' => FacultyLoadService::classUnits($meetings->first()->subject),
                'schedule' => $meetings->map(fn (ClassSchedule $s) => $s->schedule_text)->implode('; '),
                'room' => $meetings->map(fn (ClassSchedule $s) => $s->room?->code ?? 'TBA')->unique()->implode(', '),
            ])->values()->all();

        return ['classes' => $classes, 'units' => $service->load($employee, $term), 'max' => $employee->max_load_units];
    }
}
