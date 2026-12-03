<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Reports > List of Student not Enrolled: active students with no enrollment in the school year (and semester). */
class StudentsNotEnrolled extends EnrollmentReport
{
    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'List of Student not Enrolled';

    protected static ?string $title = 'Students not enrolled';

    protected static ?string $slug = 'reports/students-not-enrolled';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Student::query()->with(['gradeLevel', 'program'])->where('status', StudentStatus::Active))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable()->sortable(),
                TextColumn::make('last_name')->label('Name')->formatStateUsing(fn ($state, Student $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name'])->sortable(),
                TextColumn::make('sex')->badge()->color('gray'),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('last_enrolled')->label('Last enrolled')
                    ->state(fn (Student $record) => $record->enrollments()->with('term')->latest('term_id')->first()?->term->name)->placeholder('Never'),
                TextColumn::make('contact_no')->label('Contact no.')->placeholder('-')->toggleable(),
            ])
            ->filters([
                // Not enrolled in this school year (and, when chosen, this semester).
                Filter::make('not_enrolled')
                    ->schema([
                        Select::make('school_year_id')->label('Not enrolled in school year')
                            ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                            ->default(fn () => SchoolYear::current()?->id),
                        Select::make('semester')->label('Semester')->placeholder('Any')
                            ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    ])
                    ->query(fn (Builder $query, array $data) => $query->when($data['school_year_id'] ?? null, fn (Builder $q, $year) => $q
                        ->whereDoesntHave('enrollments', fn (Builder $e) => $e->whereHas('term', fn (Builder $t) => $t->where('school_year_id', $year)
                            ->when($data['semester'] ?? null, fn (Builder $t, $type) => $t->where('type', $type))))))
                    ->indicateUsing(fn (array $data) => ($data['school_year_id'] ?? null)
                        ? 'Not enrolled in '.SchoolYear::query()->whereKey($data['school_year_id'])->value('name')
                            .(($data['semester'] ?? null) ? ' '.TermType::from($data['semester'])->getLabel() : '')
                        : null),
                static::levelFilter(),
                static::programFilter(),
            ])
            ->emptyStateHeading('Every active student is enrolled');
    }
}
