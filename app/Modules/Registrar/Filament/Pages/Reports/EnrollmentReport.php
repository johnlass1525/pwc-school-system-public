<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Support\Filament\InSidebarSection;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Enrollment > Reports (old system's REPORTS menu): read-only lists and summaries for the registrar. Each report is a
 * table with filters that start on the current school year; the semester filter starts on the current semester.
 */
abstract class EnrollmentReport extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    /** School year filter on the term reached through $relation (e.g. "term", "enrollment.term"). */
    protected static function schoolYearFilter(string $relation): SelectFilter
    {
        return SelectFilter::make('school_year')
            ->label('School year')
            ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
            ->default(fn () => SchoolYear::current()?->id)
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn (Builder $q, $year) => $q->whereHas($relation, fn (Builder $t) => $t->where('school_year_id', $year))));
    }

    /** Semester filter (1st / 2nd Semester, Summer, Full year) on the term reached through $relation. */
    protected static function semesterFilter(string $relation): SelectFilter
    {
        return SelectFilter::make('semester')
            ->label('Semester')
            ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn (Builder $q, $type) => $q->whereHas($relation, fn (Builder $t) => $t->where('type', $type))));
    }

    /** Year level filter on a grade_level_id column (or through $relation). */
    protected static function levelFilter(?string $relation = null): SelectFilter
    {
        return SelectFilter::make('grade_level')
            ->label('Year level')
            ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $relation
                ? $q->whereHas($relation, fn (Builder $r) => $r->where('grade_level_id', $id))
                : $q->where('grade_level_id', $id)));
    }

    /** Course / strand filter on a program_id column (or through $relation). */
    protected static function programFilter(?string $relation = null): SelectFilter
    {
        return SelectFilter::make('program')
            ->label('Course / strand')
            ->options(fn () => Program::query()->orderBy('code')->pluck('code', 'id')->all())
            ->searchable()
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $relation
                ? $q->whereHas($relation, fn (Builder $r) => $r->where('program_id', $id))
                : $q->where('program_id', $id)));
    }
}
