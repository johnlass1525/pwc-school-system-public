<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\EnrollmentSubject;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Reports > Dropped Subject Student List: subjects dropped or withdrawn, with the date and reason. */
class DroppedSubjects extends EnrollmentReport
{
    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Dropped Subject Student List';

    protected static ?string $title = 'Dropped subject student list';

    protected static ?string $slug = 'reports/dropped-subjects';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => EnrollmentSubject::query()
                ->with(['enrollment.student', 'enrollment.term', 'enrollment.gradeLevel', 'enrollment.program', 'enrollment.section', 'subject', 'section'])
                ->whereIn('remark', SubjectRemark::dropped()))
            ->defaultSort('dropped_on', 'desc')
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('enrollment.student.last_name')->label('Name')->state(fn (EnrollmentSubject $record) => $record->enrollment->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('enrollment.program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('subject.code')->label('Subject')->description(fn (EnrollmentSubject $record) => $record->subject->name),
                TextColumn::make('section_name')->label('Section')->state(fn (EnrollmentSubject $record) => ClassLists::sectionName($record))->placeholder('-'),
                TextColumn::make('remark')->badge(),
                TextColumn::make('dropped_on')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('drop_reason')->label('Reason')->wrap()->placeholder('-'),
                TextColumn::make('enrollment.term.name')->label('School year / semester')->toggleable(),
            ])
            ->filters([
                static::schoolYearFilter('enrollment.term'),
                static::semesterFilter('enrollment.term'),
                SelectFilter::make('remark')->options([SubjectRemark::Dropped->value => SubjectRemark::Dropped->getLabel(), SubjectRemark::Withdrawn->value => SubjectRemark::Withdrawn->getLabel()]),
                static::levelFilter('enrollment'),
                static::programFilter('enrollment'),
            ])
            ->emptyStateHeading('No dropped or withdrawn subjects');
    }
}
