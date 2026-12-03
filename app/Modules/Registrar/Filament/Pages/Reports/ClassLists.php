<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Reports > Class Lists: the students of each subject and section (the section the student takes it in). */
class ClassLists extends EnrollmentReport
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Class Lists';

    protected static ?string $title = 'Class lists';

    protected static ?string $slug = 'reports/class-lists';

    /** Enrolled students' subjects still carried (not dropped or withdrawn). */
    public static function carried(): Builder
    {
        return EnrollmentSubject::query()
            ->with(['enrollment.student', 'enrollment.term', 'enrollment.section', 'enrollment.gradeLevel', 'enrollment.program', 'subject', 'section'])
            ->whereHas('enrollment', fn (Builder $e) => $e->where('status', EnrollmentStatus::Enrolled))
            ->where(fn (Builder $q) => $q->whereNull('remark')->orWhereNotIn('remark', SubjectRemark::dropped()));
    }

    /** The section the subject is taken in: its own section, else the student's section. */
    public static function sectionName(EnrollmentSubject $line): ?string
    {
        return $line->section?->name ?? $line->enrollment->section?->name;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => self::carried())
            ->defaultGroup(Group::make('subject_id')->label('Subject')
                ->getTitleFromRecordUsing(fn (EnrollmentSubject $record) => "{$record->subject->code} - {$record->subject->name}"))
            ->columns([
                TextColumn::make('section_name')->label('Section')->state(fn (EnrollmentSubject $record) => self::sectionName($record))->placeholder('-'),
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student')->label('Name')->state(fn (EnrollmentSubject $record) => $record->enrollment->student->full_name),
                TextColumn::make('enrollment.student.sex')->label('Sex')->badge()->color('gray'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('enrollment.program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('enrollment.term.name')->label('School year / semester')->toggleable(),
            ])
            ->filters([
                static::schoolYearFilter('enrollment.term'),
                static::semesterFilter('enrollment.term'),
                SelectFilter::make('section')->label('Section')
                    ->options(fn () => Section::query()->with('gradeLevel')->orderBy('name')->get()->mapWithKeys(fn (Section $s) => [$s->id => $s->label])->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $id) => $q
                        ->where(fn (Builder $w) => $w->where('section_id', $id)
                            ->orWhere(fn (Builder $o) => $o->whereNull('section_id')->whereHas('enrollment', fn (Builder $e) => $e->where('section_id', $id)))))),
                SelectFilter::make('subject_id')->label('Subject')
                    ->options(fn () => Subject::query()->orderBy('code')->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])->all())
                    ->searchable(),
                static::levelFilter('enrollment'),
                static::programFilter('enrollment'),
            ]);
    }
}
