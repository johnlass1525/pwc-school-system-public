<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use UnitEnum;

/**
 * Registrar > Grades (old system's GRADES menu): grading system, grade sheets and their verification, final report,
 * releasing, certification, modification and INC conversion. Each page needs its page access and one of $permissions.
 */
abstract class GradesPage extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $navigationParentItem = 'Grades';

    /** @var array<int, string> any one of these opens the page */
    protected static array $permissions = ['registrar.view'];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return PageAccess::allows(static::class) && $user !== null
            && collect(static::$permissions)->contains(fn (string $permission) => $user->can($permission));
    }

    /** @return array<int, string> terms, newest school year first: id => "2026-2027 1st Semester" */
    public static function termOptions(): array
    {
        return Term::query()->with('schoolYear')->get()
            ->sortByDesc(fn (Term $t) => [$t->schoolYear->starts_on?->timestamp ?? 0, $t->type->value])
            ->mapWithKeys(fn (Term $t) => [$t->id => $t->name])->all();
    }

    /** Student picker: search by student ID or name; picking one clears the enrollment. */
    protected static function studentSelect(): Select
    {
        return Select::make('student_id')
            ->label('Student')
            ->placeholder('Search by student ID or name')
            ->searchable()
            ->live()
            ->getSearchResultsUsing(fn (string $search) => Student::query()
                ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%"))
                ->orderBy('last_name')->limit(20)->get()
                ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
            ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
            ->afterStateUpdated(fn (Set $set) => $set('enrollment_id', null));
    }

    /** The student's enrollments, newest first. */
    protected static function enrollmentSelect(): Select
    {
        return Select::make('enrollment_id')
            ->label('School year / semester')
            ->live()
            ->options(fn (Get $get) => $get('student_id') ? Enrollment::query()->with(['term.schoolYear', 'gradeLevel'])
                ->where('student_id', $get('student_id'))->get()
                ->sortByDesc(fn (Enrollment $e) => [$e->term->schoolYear->starts_on?->timestamp ?? 0, $e->term_id])
                ->mapWithKeys(fn (Enrollment $e) => [$e->id => "{$e->term->name} · {$e->gradeLevel->name}"])->all() : [])
            ->visible(fn (Get $get) => filled($get('student_id')));
    }
}
