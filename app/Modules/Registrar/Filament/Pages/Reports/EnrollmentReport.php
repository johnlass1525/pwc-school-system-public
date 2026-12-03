<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Support\Filament\InSidebarSection;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Contracts\HasLabel;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use UnitEnum;

/**
 * Enrollment > Reports (old system's REPORTS menu): read-only lists and summaries for the registrar. Each report is a
 * table with filters that start on the current school year; the semester filter starts on the current semester.
 */
abstract class EnrollmentReport extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * Print what the table shows: its visible columns and every row matching the filters and search (not only this
     * page), in its order, under the group titles; the active filters are the subtitle.
     *
     * @return array<string, mixed>
     */
    protected function printPayload(): array
    {
        $table = $this->getTable();
        $columns = collect($table->getVisibleColumns())->values();
        $group = $table->getGrouping();

        $rows = $this->getFilteredSortedTableQuery()->get()
            ->map(fn (Model $record) => [
                'group' => $group ? trim(strip_tags((string) $group->getTitle($record))) : null,
                'cells' => $columns->map(fn (Column $column) => self::cellText($column->record($record)))->all(),
            ]);
        if ($group) {
            $rows = $rows->sortBy('group'); // keep each group's rows together, in table order
        }

        return [
            'subtitle' => collect($table->getFilters())->flatMap(fn ($filter) => $filter->getIndicators())
                ->map(fn ($indicator) => strip_tags((string) $indicator->getLabel()))->implode(' · '),
            'columns' => $columns->map(fn (Column $column) => strip_tags((string) $column->getLabel()))->all(),
            'rows' => $rows->values()->all(),
        ];
    }

    /** A cell as plain text: formatted like the table (labels, dates), lists one per line, "-" when empty. */
    private static function cellText(Column $column): string
    {
        $state = $column->getState();
        $values = $state instanceof Collection ? $state : collect(is_array($state) ? $state : [$state]);

        $text = $values->map(function ($value) use ($column) {
            if ($value === null || $value === '') {
                return '';
            }
            $formatted = $column instanceof TextColumn ? $column->formatState($value) : $value;

            return trim(strip_tags((string) match (true) {
                $formatted instanceof HasLabel => $formatted->getLabel(),
                $formatted instanceof \BackedEnum => $formatted->value,
                $formatted instanceof \DateTimeInterface => $formatted->format('M j, Y'),
                default => $formatted,
            }));
        })->filter(fn (string $v) => $v !== '')->implode("\n");

        return $text !== '' ? $text : '-';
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
