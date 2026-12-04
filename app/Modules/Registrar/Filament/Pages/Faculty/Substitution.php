<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\FacultySubjects;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\ClassSubstitution;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Faculty > Substitution: a substitute handles a class for a period (the instructor on leave or absent). The
 * substitute may teach the subject and has no class of their own at that time (FacultyLoadService::substitute).
 */
class Substitution extends EnrollmentReport
{
    protected static ?string $navigationParentItem = 'Faculty';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Substitution';

    protected static ?string $title = 'Substitution';

    protected static ?string $slug = 'faculty/substitution';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('substitute')->label('New substitution')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => FacultySubjects::canEdit())
                ->schema([
                    Select::make('class_schedule_id')->label('Class')
                        ->options(fn () => ClassSchedule::query()->with(['subject', 'section', 'instructor'])
                            ->where('term_id', Term::current()?->id ?? 0)->orWhereHas('term', fn ($t) => $t->where('type', 'full_year')->whereHas('schoolYear', fn ($y) => $y->where('is_current', true)))
                            ->get()->sortBy(fn ($c) => [$c->subject->code, $c->section->name])
                            ->mapWithKeys(fn (ClassSchedule $c) => [$c->id => "{$c->subject->code} · {$c->section->name} · {$c->schedule_text} · ".($c->instructor?->full_name ?? 'TBA')])->all())
                        ->searchable()->required()->live()
                        ->helperText('Classes of the current semester and school year.'),
                    Select::make('substitute_id')->label('Substitute')
                        ->options(fn (Get $get) => ($class = ClassSchedule::query()->find($get('class_schedule_id')))
                            ? app(FacultyLoadService::class)->faculty($class->term)->reject(fn (Employee $e) => $e->id === $class->instructor_id)
                                ->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name])->all()
                            : [])
                        ->searchable()->required(),
                    DatePicker::make('starts_on')->label('From')->required()->default(today()),
                    DatePicker::make('ends_on')->label('To')->required()->default(today()),
                    TextInput::make('reason')->required()->minLength(5)->maxLength(255)->placeholder('e.g. instructor on sick leave'),
                ])
                ->action(function (array $data, Action $action) {
                    try {
                        $sub = app(FacultyLoadService::class)->substitute(ClassSchedule::query()->with('subject')->findOrFail($data['class_schedule_id']),
                            Employee::query()->findOrFail($data['substitute_id']), $data['starts_on'], $data['ends_on'], $data['reason']);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title("{$sub->substitute->full_name} substitutes in {$sub->classSchedule->subject->code}")->send();
                }),
            ...parent::getHeaderActions(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSubstitution::query()->with(['classSchedule.subject', 'classSchedule.section', 'classSchedule.instructor', 'classSchedule.term', 'substitute', 'creator']))
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('classSchedule.subject.code')->label('Subject')->weight('bold')->searchable()
                    ->description(fn (ClassSubstitution $record) => $record->classSchedule->section->name),
                TextColumn::make('classSchedule.schedule_text')->label('Schedule'),
                TextColumn::make('classSchedule.instructor.full_name')->label('Instructor')->placeholder('TBA'),
                TextColumn::make('substitute.full_name')->label('Substitute')->weight('bold'),
                TextColumn::make('starts_on')->label('From')->date('M j, Y')->sortable(),
                TextColumn::make('ends_on')->label('To')->date('M j, Y'),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('creator.name')->label('Entered by')->placeholder('-')->toggleable(),
            ])
            ->filters([
                static::schoolYearFilter('classSchedule.term'),
                static::semesterFilter('classSchedule.term'),
            ])
            ->recordActions([
                DeleteAction::make()->label('Cancel')->visible(fn () => FacultySubjects::canEdit()),
            ])
            ->emptyStateHeading('No substitutions');
    }
}
