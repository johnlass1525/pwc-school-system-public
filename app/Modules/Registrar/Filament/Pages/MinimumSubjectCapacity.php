<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Services\SubjectCapacityService;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class MinimumSubjectCapacity extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Min. Subject Capacity';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.setup');
    }

    public function getSubheading(): string
    {
        return 'Set the minimum class size for each scheduled subject and section. Registrars can continue advising students while a class is below its minimum.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => app(SubjectCapacityService::class)->offerings())
            ->defaultSort('class_schedules.id', 'desc')
            ->columns([
                TextColumn::make('term.name')->label('School year / semester'),
                TextColumn::make('section.name')->label('Section')->searchable(),
                TextColumn::make('subject.code')->label('Subject code')->searchable(),
                TextColumn::make('subject.name')->label('Subject title')->searchable()->wrap(),
                TextColumn::make('enrolled_students')->label('Enrolled'),
                TextColumn::make('section.capacity')->label('Section capacity')->placeholder('—'),
                TextColumn::make('minimum_students')->label('Minimum')->placeholder('—'),
                TextColumn::make('minimum_status')->label('Status')->badge()->state(fn (ClassSchedule $record): ?string => match (true) {
                    $record->minimum_students === null => null,
                    $record->enrolled_students < $record->minimum_students => 'Below minimum',
                    default => 'Minimum met',
                })->color(fn (string $state): string => $state === 'Below minimum' ? 'warning' : 'success')->placeholder('—'),
            ])
            ->filters([YearSemesterPicker::schoolYearFilter(), YearSemesterPicker::semesterFilter()])
            ->recordActions([
                Action::make('setMinimum')->label('Set minimum')
                    ->fillForm(fn (ClassSchedule $record): array => ['minimum_students' => $record->minimum_students])
                    ->schema([
                        TextInput::make('minimum_students')->label('Minimum students')->integer()->minValue(1)
                            ->maxValue(fn (ClassSchedule $record): int => $record->section?->capacity ?: 65535)
                            ->helperText('Leave blank to clear the minimum.'),
                    ])
                    ->action(function (ClassSchedule $record, array $data, Action $action): void {
                        abort_unless(static::canAccess(), 403);

                        try {
                            app(SubjectCapacityService::class)->setMinimum($record, filled($data['minimum_students'] ?? null) ? (int) $data['minimum_students'] : null);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Unable to save minimum')
                                ->body($exception->validator->errors()->first())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title('Subject minimum saved')->send();
                    }),
            ])
            ->emptyStateHeading('No scheduled subjects match these filters');
    }
}
