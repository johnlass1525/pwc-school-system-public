<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Services\FacultyLoadService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Faculty > Loading/Scheduling: the semester's classes with their instructor; give a class to a faculty member,
 * change or remove its instructor (the can-teach list, maximum load and time conflicts are checked).
 */
class LoadingScheduling extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Faculty';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Loading/Scheduling';

    protected static ?string $title = 'Faculty loading and scheduling';

    protected static ?string $slug = 'faculty/loading';

    /** @return array<int, string> faculty of the class's semester with their current load */
    private static function facultyOptions(ClassSchedule $class): array
    {
        $service = app(FacultyLoadService::class);

        return $service->faculty($class->term)->mapWithKeys(fn (Employee $e) => [$e->id => sprintf('%s · %.1f%s units',
            $e->full_name, $service->load($e, $class->term), $e->max_load_units !== null ? ' / '.number_format((float) $e->max_load_units, 1) : '')])->all();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section', 'room', 'instructor', 'term']))
            ->defaultSort('section_id')
            ->columns([
                TextColumn::make('section.name')->label('Section')->sortable(),
                TextColumn::make('subject.code')->label('Code')->weight('bold')->searchable(),
                TextColumn::make('subject.name')->label('Subject')->searchable()->wrap(),
                TextColumn::make('units')->label('Units')->state(fn (ClassSchedule $record) => number_format(FacultyLoadService::classUnits($record->subject), 1)),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('room.code')->label('Room')->placeholder('TBA'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA')->color(fn ($state) => $state ? null : 'danger'),
            ])
            ->filters([
                static::schoolYearFilter('term'),
                static::semesterFilter('term'),
                SelectFilter::make('instructor')->label('Instructor')
                    ->options(fn () => ['tba' => 'No instructor yet (TBA)'] + Employee::query()->active()->orderBy('last_name')->get()->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name])->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'tba' => $query->whereNull('instructor_id'),
                        default => $query->where('instructor_id', $data['value']),
                    }),
                static::levelFilter('section'),
            ])
            ->recordActions([
                Action::make('assign')
                    ->label(fn (ClassSchedule $record) => $record->instructor_id ? 'Change instructor' : 'Assign')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn () => FacultySubjects::canEdit())
                    ->schema(fn (ClassSchedule $record) => [
                        Select::make('employee_id')->label('Faculty')->options(self::facultyOptions($record))->searchable()->required()
                            ->default($record->instructor_id),
                    ])
                    ->action(function (ClassSchedule $record, array $data, Action $action) {
                        $service = app(FacultyLoadService::class);
                        $previous = $record->instructor_id;
                        try {
                            if ($previous && (int) $data['employee_id'] !== $previous) {
                                $service->unassign($record);
                            }
                            $service->assign(Employee::query()->findOrFail($data['employee_id']), $record->refresh());
                        } catch (ValidationException $e) {
                            if ($previous) {
                                $record->update(['instructor_id' => $previous]); // keep the old instructor
                            }
                            Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title("{$record->subject->code} · {$record->section->name}: ".$record->refresh()->instructor?->full_name)->send();
                    }),
                Action::make('remove')->label('Remove instructor')->icon(Heroicon::OutlinedUserMinus)->color('danger')
                    ->visible(fn (ClassSchedule $record) => $record->instructor_id && FacultySubjects::canEdit())
                    ->requiresConfirmation()
                    ->action(fn (ClassSchedule $record) => app(FacultyLoadService::class)->unassign($record)),
            ]);
    }
}
