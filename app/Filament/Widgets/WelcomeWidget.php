<?php

namespace App\Filament\Widgets;

use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\ClassPrograms;
use App\Modules\Registrar\Filament\Pages\EncodeGrades;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Filament\Resources\Sections\SectionResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use App\Services\DashboardService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

/** Greeting, school year / term, and shortcuts to the pages this user can open. */
class WelcomeWidget extends Widget
{
    protected static ?int $sort = -10;

    /** Top of the page: render with the page, not after it loads. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.welcome';

    /** @return array<int, array{label: string, url: string, icon: Heroicon, color: string}> */
    public function actions(): array
    {
        $user = auth()->user();
        $candidates = [
            ['Enroll student', fn () => EnrollmentResource::canAccess() && $user->can('create', Enrollment::class), fn () => EnrollmentResource::getUrl('create'), Heroicon::OutlinedClipboardDocumentCheck, 'primary'],
            ['New student', fn () => StudentResource::canAccess() && $user->can('create', Student::class), fn () => StudentResource::getUrl('create'), Heroicon::OutlinedUserPlus, 'primary'],
            ['Class programs', fn () => ClassPrograms::canAccess(), fn () => ClassPrograms::getUrl(), Heroicon::OutlinedCalendarDays, 'info'],
            ['Encode grades', fn () => EncodeGrades::canAccess(), fn () => EncodeGrades::getUrl(), Heroicon::OutlinedPencilSquare, 'info'],
            ['Sections', fn () => SectionResource::canAccess(), fn () => SectionResource::getUrl('index'), Heroicon::OutlinedRectangleGroup, 'gray'],
            ['Curricula', fn () => CurriculumResource::canAccess(), fn () => CurriculumResource::getUrl('index'), Heroicon::OutlinedBookOpen, 'gray'],
            ['New employee', fn () => EmployeeResource::canAccess() && $user->can('create', Employee::class), fn () => EmployeeResource::getUrl('create'), Heroicon::OutlinedIdentification, 'success'],
            ['Leave requests', fn () => LeaveRequestResource::canAccess(), fn () => LeaveRequestResource::getUrl('index'), Heroicon::OutlinedCalendar, 'success'],
            ['Attendance', fn () => AttendanceLogResource::canAccess(), fn () => AttendanceLogResource::getUrl('index'), Heroicon::OutlinedClock, 'success'],
            ['User accounts', fn () => UserResource::canAccess(), fn () => UserResource::getUrl('index'), Heroicon::OutlinedUserCircle, 'warning'],
        ];

        return collect($candidates)
            ->filter(fn (array $a) => ($a[1])())
            ->map(fn (array $a) => ['label' => $a[0], 'url' => ($a[2])(), 'icon' => $a[3], 'color' => $a[4]])
            ->values()
            ->all();
    }

    protected function getViewData(): array
    {
        $service = app(DashboardService::class);

        return [
            'greeting' => $service->greeting(),
            'name' => str(auth()->user()->name)->before(' ')->value() ?: auth()->user()->name,
            'schoolYear' => $service->schoolYear()?->name,
            'term' => $service->currentTerm()?->type->getLabel(),
            'actions' => $this->actions(),
        ];
    }
}
