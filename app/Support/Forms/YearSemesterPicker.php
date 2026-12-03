<?php

namespace App\Support\Forms;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * School year and semester as two dropdowns instead of one "2026-2027 1st Semester" list. The semester dropdown
 * holds the real field (a term id, or an enrollment id). An empty field starts on the current school year and
 * semester (School years > Set as current), or on the current school year's Full year when the list offers only
 * full-year terms (Pre-Nursery to Grade 10, Senior High); see Term::defaultFor().
 *
 *     ...YearSemesterPicker::make('term_id', YearSemesterPicker::terms()),
 *     ...YearSemesterPicker::make('enrollment_id', YearSemesterPicker::enrollments(fn (Get $get) => ...)),
 *
 * The second element is the semester Select: chain it like any field (required, live, afterStateUpdated...).
 * Code that sets the field directly should also set "{field}_year" (see yearOf()).
 */
class YearSemesterPicker
{
    /**
     * @param  Closure(Get): Collection<int, array{value: int|string, year: string, label: string, term?: int}>  $items
     * @return array{0: Select, 1: Select}
     */
    public static function make(string $field, Closure $items, string $semesterLabel = 'Semester', bool $startOnCurrent = true): array
    {
        $yearField = self::yearField($field);
        $list = fn (Get $get): Collection => $items($get);
        $year = function (Get $get) use ($list, $yearField): ?string {
            $years = $list($get)->pluck('year')->unique();

            return $years->contains($get($yearField)) ? $get($yearField) : self::defaultYear($years);
        };

        return [
            Select::make($yearField)
                ->label('School year')
                ->options(fn (Get $get) => $list($get)->pluck('year', 'year')->unique()->all())
                ->placeholder('Choose')
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(function (Select $component, Get $get, Set $set, $state) use ($list, $field) {
                    $current = $list($get)->first(fn ($i) => (string) $i['value'] === (string) $get($field));
                    if ($current && $current['year'] === $state) {
                        return;
                    }
                    $options = $list($get)->where('year', $state);
                    $set($field, $options->count() === 1 ? $options->first()['value'] : null);
                    // Let the semester field's own hooks run (e.g. reset the section that depends on it).
                    $component->getContainer()->getComponent(fn ($c) => $c instanceof Select && $c->getName() === $field, withHidden: true)?->callAfterStateUpdated();
                }),
            Select::make($field)
                ->label($semesterLabel)
                ->placeholder('Choose')
                ->options(fn (Get $get) => $list($get)->where('year', $year($get))->pluck('label', 'value')->all())
                ->afterStateHydrated(function (Get $get, Set $set, $state) use ($list, $yearField, $field, $startOnCurrent) {
                    if (($state === null || $state === '') && $startOnCurrent && ($start = self::currentValue($list($get))) !== null) {
                        $set($field, $state = $start);
                    }
                    $set($yearField, self::yearOf($list($get), $state) ?? self::defaultYear($list($get)->pluck('year')->unique()));
                }),
        ];
    }

    /**
     * Configure the semester Select of a pair and return the pair: ...tap(make(...), fn (Select $s) => $s->required()).
     *
     * @param  array{0: Select, 1: Select}  $pair
     * @param  Closure(Select): Select  $configure
     * @return array{0: Select, 1: Select}
     */
    public static function tap(array $pair, Closure $configure): array
    {
        return [$pair[0], $configure($pair[1])];
    }

    public static function yearField(string $field): string
    {
        return $field.'_year';
    }

    /** @param  Collection<int, array{value: int|string, year: string, label: string}>  $items */
    public static function yearOf(Collection $items, mixed $value): ?string
    {
        return $value === null || $value === '' ? null : $items->first(fn ($i) => (string) $i['value'] === (string) $value)['year'] ?? null;
    }

    /**
     * The listed item of the current semester, else of the current school year's Full year (a list of full-year
     * terms only, as for Pre-Nursery to Grade 10 and Senior High), else none.
     *
     * @param  Collection<int, array{value: int|string, year: string, label: string, term?: int}>  $items
     */
    public static function currentValue(Collection $items): int|string|null
    {
        foreach ([Term::current(), Term::defaultFor(\App\Modules\Registrar\Enums\Department::Preschool)] as $term) {
            $item = $term ? $items->first(fn ($i) => (int) ($i['term'] ?? 0) === $term->id) : null;
            if ($item) {
                return $item['value'];
            }
        }

        return null;
    }

    /** The current school year if listed, else the latest listed. */
    private static function defaultYear(Collection $years): ?string
    {
        $current = SchoolYear::query()->where('is_current', true)->value('name');

        return $years->contains($current) ? $current : $years->first();
    }

    /**
     * Terms as items, newest school year first, semesters in order.
     *
     * @param  (Closure(\Illuminate\Database\Eloquent\Builder, Get): mixed)|null  $scope  extra conditions on the terms query
     * @return Closure(Get): Collection<int, array{value: int, year: string, label: string}>
     */
    public static function terms(?Closure $scope = null, ?Closure $filter = null): Closure
    {
        return function (Get $get) use ($scope, $filter): Collection {
            $query = Term::query()->with('schoolYear')
                ->join('school_years', 'school_years.id', '=', 'terms.school_year_id')
                ->orderByDesc('school_years.starts_on')->select('terms.*');
            if ($scope) {
                $scope($query, $get);
            }

            return $query->get()
                ->filter(fn (Term $t) => ! $filter || $filter($t, $get))
                ->sortBy(fn (Term $t) => [-($t->schoolYear->starts_on?->timestamp ?? 0), array_search($t->type, TermType::cases(), true)])
                ->map(fn (Term $t) => ['value' => $t->id, 'year' => $t->schoolYear->name, 'label' => $t->type->getLabel(), 'term' => $t->id])
                ->values();
        };
    }

    /**
     * Enrollments as items (value = enrollment id), e.g. a student's enrollments.
     *
     * @param  Closure(Get): iterable<Enrollment>  $enrollments
     * @return Closure(Get): Collection<int, array{value: int, year: string, label: string}>
     */
    public static function enrollments(Closure $enrollments): Closure
    {
        return fn (Get $get): Collection => collect($enrollments($get))
            ->each(fn (Enrollment $e) => $e->loadMissing('term.schoolYear'))
            ->sortBy(fn (Enrollment $e) => [-($e->term->schoolYear->starts_on?->timestamp ?? 0), array_search($e->term->type, TermType::cases(), true)])
            ->map(fn (Enrollment $e) => ['value' => $e->id, 'year' => $e->term->schoolYear->name, 'label' => $e->term->type->getLabel(), 'term' => $e->term_id])
            ->values();
    }

    /** Table filter on the semester (term type) of a related term; pair it with a School year filter. */
    public static function semesterFilter(string $relation = 'term', string $name = 'semester'): SelectFilter
    {
        return SelectFilter::make($name)
            ->label('Semester')
            ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn (Builder $q, $type) => $q->whereHas($relation, fn (Builder $t) => $t->where('type', $type))));
    }

    /**
     * Table filter on the school year of a related term; starts on the current school year. (The semester filter
     * starts empty: a list mixes College semesters with full-year Pre-Nursery to Grade 10 and Senior High.)
     */
    public static function schoolYearFilter(string $relation = 'term', string $name = 'school_year'): SelectFilter
    {
        return SelectFilter::make($name)
            ->label('School year')
            ->default(fn () => SchoolYear::current()?->id)
            ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn (Builder $q, $year) => $q->whereHas($relation, fn (Builder $t) => $t->where('school_year_id', $year))));
    }

    /** Term items without a form (e.g. for table filters or pages that set the year themselves). */
    public static function termItems(?Closure $filter = null): Collection
    {
        return Term::query()->with('schoolYear')->get()
            ->filter(fn (Term $t) => ! $filter || $filter($t))
            ->sortBy(fn (Term $t) => [-($t->schoolYear->starts_on?->timestamp ?? 0), array_search($t->type, TermType::cases(), true)])
            ->map(fn (Term $t) => ['value' => $t->id, 'year' => $t->schoolYear->name, 'label' => $t->type->getLabel(), 'term' => $t->id])
            ->values();
    }
}
