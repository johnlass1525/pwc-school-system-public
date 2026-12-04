<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;

/** Faculty > View/Print Plotted Load: the faculty member's classes by day of the week, as a timetable. */
class PlottedLoad extends FacultyTermPage
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'View/Print Plotted Load';

    protected static ?string $title = 'Plotted load';

    protected static ?string $slug = 'faculty/plotted-load';

    protected function facultyView(): string
    {
        return 'plotted-load';
    }

    protected function facultyData(Employee $employee, Term $term): array
    {
        $service = app(FacultyLoadService::class);

        return ['days' => $service->plot($employee, $term), 'units' => $service->load($employee, $term)];
    }
}
