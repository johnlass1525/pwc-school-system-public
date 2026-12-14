<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Support\Filament\InSidebarSection;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use UnitEnum;

/**
 * Enrollment > Change of Subjects pages that work on one student's enrollment (student ID and school year / semester
 * picker, student details, the current load). Each page adds its own fields and action.
 */
abstract class ChangeOfSubjectsPage extends Page
{
    use InSidebarSection;
    use PicksStudentEnrollment;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Change of Subjects';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->form->fill([...$this->pickerDefaults(), ...$this->blankFields()]);
    }

    /** A new student or semester clears the page's own fields. */
    protected function afterPick(): void
    {
        $this->forget();
        $this->data = [...$this->data, ...$this->blankFields()];
    }

    /** @return array<string, mixed> the page's own fields, empty */
    protected function blankFields(): array
    {
        return [];
    }

    /** @return array<string, mixed> the load table's data (student details for the printout) */
    protected function loadData(bool $withStudent = false): array
    {
        $e = $this->enrollment();
        if (! $e) {
            return ['rows' => []];
        }

        return [
            'rows' => $this->remember('load', fn () => app(ChangeOfSubjectsService::class)->loadRows($e)),
            'student' => $withStudent ? [
                'name' => $e->student->full_name, 'no' => $e->student->student_no, 'term' => $e->term->name,
                'course' => $e->program ? "{$e->program->code} - {$e->program->name}" : '-',
                'level' => (string) $e->gradeLevel?->name, 'section' => $e->section?->name ?? '-',
            ] : null,
        ];
    }

    /** @return array<int, Component> student details and current load */
    protected function studentAndLoad(): array
    {
        return [
            Section::make('Student')->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => $this->studentEntries()),
            Section::make('Current load')->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema([View::make('registrar::change-of-subjects.load')->viewData(fn () => $this->loadData())]),
        ];
    }
}
