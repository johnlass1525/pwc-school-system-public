<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Reports > Enrollment Lists: students enrolled in a school year / semester, by year level, course and section. */
class EnrollmentLists extends EnrollmentReport
{
    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Enrollment Lists';

    protected static ?string $title = 'Enrollment lists';

    protected static ?string $slug = 'reports/enrollment-lists';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Enrollment::query()->with(['student', 'term', 'gradeLevel', 'program', 'section']))
            ->defaultSort('grade_level_id')
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('student.sex')->label('Sex')->badge()->color('gray'),
                TextColumn::make('term.name')->label('School year / semester'),
                TextColumn::make('gradeLevel.name')->label('Year level')->sortable(),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('load_type')->label('Load')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('enrolled_at')->label('Enrolled')->date('M j, Y')->sortable(),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                static::levelFilter(),
                static::programFilter(),
                SelectFilter::make('section_id')->label('Section')
                    ->options(fn () => Section::query()->with('gradeLevel')->orderBy('name')->get()->mapWithKeys(fn (Section $s) => [$s->id => $s->label])->all())
                    ->searchable(),
                SelectFilter::make('load_type')->label('Load')->options(LoadType::class),
                SelectFilter::make('status')->options(EnrollmentStatus::class)->default(EnrollmentStatus::Enrolled->value),
            ])
            ->recordUrl(fn (Enrollment $record) => EnrollmentResource::getUrl('view', ['record' => $record]));
    }
}
