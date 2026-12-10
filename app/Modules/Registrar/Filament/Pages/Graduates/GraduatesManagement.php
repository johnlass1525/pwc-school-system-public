<?php

namespace App\Modules\Registrar\Filament\Pages\Graduates;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GraduationHonor;
use App\Modules\Registrar\Models\Graduation;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Graduates > Graduates Management: the graduates recorded (from Candidates for Graduation or added here), by year of
 * graduation. Edit the date, honors and CHED Special Order number; revoke a graduation recorded by mistake; add a
 * graduate, e.g. one who finished before this system (the curriculum check can then be skipped, with remarks).
 */
class GraduatesManagement extends GraduatesReport
{
    protected static ?string $title = 'Graduates Management';

    protected static ?string $slug = 'graduates/management';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Graduation::query()->with(['student', 'program', 'recorder']))
            ->defaultSort('graduated_on', 'desc')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No graduates recorded')
            ->columns(static::graduateColumns())
            ->filters([
                static::graduationYearFilter()->default(fn () => (string) now()->year),
                static::graduationProgramFilter(),
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('honor')->label('Honors')->options(GraduationHonor::class),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => static::canRecord())
                    ->fillForm(fn (Graduation $record) => [
                        'graduated_on' => $record->graduated_on->toDateString(),
                        'honor' => $record->honor?->value,
                        'special_order_no' => $record->special_order_no,
                        'remarks' => $record->remarks,
                    ])
                    ->schema(static::graduationFields())
                    ->action(function (Graduation $record, array $data) {
                        abort_unless(static::canRecord(), 403);
                        $record->update($data);
                        Notification::make()->success()->title('Graduation record saved')->send();
                    }),
                Action::make('revoke')->label('Revoke')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn () => static::canRecord())
                    ->modalHeading(fn (Graduation $record) => "Revoke {$record->student->full_name}'s graduation?")
                    ->modalDescription('For a graduation recorded by mistake. It is kept in the audit log; the student becomes Active again.')
                    ->schema([Textarea::make('reason')->required()->maxLength(500)])
                    ->action(function (Graduation $record, array $data) {
                        abort_unless(static::canRecord(), 403);
                        $this->graduations()->revoke($record, $data['reason']);
                        Notification::make()->success()->title('Graduation revoked')->send();
                    }),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addGraduate')->label('Add graduate')->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => static::canRecord())
                ->modalDescription('Records a student who passed every subject of the curriculum. For one who finished before this system, skip the check and say why in the remarks.')
                ->schema([
                    Select::make('student_id')->label('Student')->required()->searchable()
                        ->placeholder('Search by student ID or name')
                        ->getSearchResultsUsing(fn (string $search) => Student::query()
                            ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")
                                ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                            ->orderBy('last_name')->limit(20)->get()
                            ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                        ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null),
                    ...static::graduationFields(),
                    Toggle::make('skip_check')->label('Finished before this system (skip the curriculum check)'),
                ])
                ->action(function (array $data, Action $action) {
                    abort_unless(static::canRecord(), 403);
                    $student = Student::query()->findOrFail($data['student_id']);
                    try {
                        $this->graduations()->graduate($student, $data, auth()->user(), checkCurriculum: ! ($data['skip_check'] ?? false));
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not recorded')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title("{$student->full_name} recorded as a graduate")->send();
                }),
            ...parent::getHeaderActions(),
        ];
    }

    /** @return array<int, TextColumn> */
    public static function graduateColumns(): array
    {
        return [
            TextColumn::make('student.student_no')->label('Student ID')->searchable(),
            TextColumn::make('student.last_name')->label('Name')->state(fn (Graduation $record) => $record->student->full_name)
                ->url(fn (Graduation $record) => StudentResource::getUrl('view', ['record' => $record->student_id]))
                ->searchable(['last_name', 'first_name'])->sortable(),
            TextColumn::make('program.code')->label('Course / strand')->placeholder('-')
                ->state(fn (Graduation $record) => $record->program?->code ?? $record->department?->getLabel()),
            TextColumn::make('graduated_on')->label('Date of graduation')->date('M j, Y')->sortable(),
            TextColumn::make('honor')->label('Honors')->placeholder('-'),
            TextColumn::make('special_order_no')->label('Special Order no.')->placeholder('-')->searchable(),
            TextColumn::make('recorder.name')->label('Recorded by')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    public static function graduationYearFilter(string $name = 'year'): SelectFilter
    {
        return SelectFilter::make($name)->label('Year graduated')
            ->options(fn () => Graduation::query()->pluck('graduated_on')->map(fn ($date) => $date->format('Y'))
                ->push((string) now()->year)->unique()->sortDesc()->mapWithKeys(fn ($y) => [$y => $y])->all())
            ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                fn (Builder $q, $year) => $q->whereBetween('graduated_on', ["{$year}-01-01", "{$year}-12-31"])));
    }

    public static function graduationProgramFilter(): SelectFilter
    {
        return SelectFilter::make('program_id')->label('Course / strand')->relationship('program', 'code')->searchable()->preload();
    }
}
