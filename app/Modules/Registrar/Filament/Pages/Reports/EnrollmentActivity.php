<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Models\User;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\SubjectChange;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use OwenIt\Auditing\Models\Audit;

/**
 * Reports > Enrollment Add/Drop/Advised by Information: who advised (enrolled) each student and when, and the subjects
 * added, dropped or withdrawn afterwards (change of subjects), with who made the last change.
 */
class EnrollmentActivity extends EnrollmentReport
{
    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Enrollment Add/Drop/Advised by Information';

    protected static ?string $title = 'Enrollment add / drop / advised by';

    protected static ?string $slug = 'reports/enrollment-add-drop-advised';

    /** The user who saved the enrollment (the adviser), from the audit log. */
    public static function advisedBy(Enrollment $enrollment): ?string
    {
        return Audit::query()->where('auditable_type', $enrollment->getMorphClass())->where('auditable_id', $enrollment->id)
            ->where('event', 'created')->first()?->user?->name;
    }

    /** "ITCC 001, GECC 001" for the subject changes of one kind. */
    private static function changed(Enrollment $enrollment, array $actions): string
    {
        return $enrollment->subjectChanges->whereIn('action', $actions)->map(fn (SubjectChange $c) => $c->subject?->code)->filter()->unique()->implode(', ');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Enrollment::query()->with(['student', 'term', 'gradeLevel', 'program', 'section', 'subjectChanges.subject', 'subjectChanges.changer']))
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student.last_name')->label('Name')->state(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('term.name')->label('School year / semester'),
                TextColumn::make('gradeLevel.name')->label('Year level'),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('enrolled_at')->label('Advised on')->date('M j, Y')->sortable(),
                TextColumn::make('advised_by')->label('Advised by')->state(fn (Enrollment $record) => self::advisedBy($record))->placeholder('-'),
                TextColumn::make('added')->label('Added')->state(fn (Enrollment $record) => self::changed($record, ['add', 'restore']))->placeholder('-')->wrap(),
                TextColumn::make('dropped')->label('Dropped / withdrawn')->state(fn (Enrollment $record) => self::changed($record, ['drop', 'withdraw', 'remove']))->placeholder('-')->wrap(),
                TextColumn::make('last_change')->label('Last change by')
                    ->state(fn (Enrollment $record) => ($c = $record->subjectChanges->sortByDesc('id')->first())
                        ? "{$c->changer?->name} · {$c->created_at?->format('M j, Y')}" : null)
                    ->placeholder('-'),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                SelectFilter::make('activity')->label('Shows')
                    ->options(['added' => 'With added subjects', 'dropped' => 'With dropped / withdrawn subjects', 'none' => 'No change of subjects'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'added' => $query->whereHas('subjectChanges', fn (Builder $c) => $c->whereIn('action', ['add', 'restore'])),
                        'dropped' => $query->whereHas('subjectChanges', fn (Builder $c) => $c->whereIn('action', ['drop', 'withdraw', 'remove'])),
                        'none' => $query->whereDoesntHave('subjectChanges'),
                        default => $query,
                    }),
                SelectFilter::make('advised_by')->label('Advised by')
                    ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $q, $userId) => $q->whereIn('id',
                        Audit::query()->where('auditable_type', (new Enrollment)->getMorphClass())->where('event', 'created')->where('user_id', $userId)->select('auditable_id')))),
                static::levelFilter(),
                static::programFilter(),
            ])
            ->recordUrl(fn (Enrollment $record) => EnrollmentResource::getUrl('view', ['record' => $record]));
    }
}
