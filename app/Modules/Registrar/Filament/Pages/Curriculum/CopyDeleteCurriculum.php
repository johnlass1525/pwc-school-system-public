<?php

namespace App\Modules\Registrar\Filament\Pages\Curriculum;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Services\CurriculumService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Curriculum > Copy/Delete Curriculum (old system's page): every curriculum with Copy (a new curriculum year with all
 * its subjects and prerequisites, CurriculumService::duplicate) and Delete (only a curriculum no student, enrollment
 * or class schedule uses; soft deleted and audited).
 */
class CopyDeleteCurriculum extends CurriculumPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Copy/Delete Curriculum';

    protected static ?string $title = 'Copy/Delete Curriculum';

    protected static ?string $slug = 'curriculum/copy-delete';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Curriculum::query()->with('program')->withCount('subjects'))
            ->heading('Curricula')
            ->defaultSort('code')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(15)
            ->columns([
                TextColumn::make('code')->label('Curriculum')->searchable()->sortable(),
                TextColumn::make('name')->label('Title')->searchable()->wrap(),
                TextColumn::make('program.code')->label('Course / Strand')->placeholder('-')->searchable(),
                TextColumn::make('department')->badge()->color('gray'),
                TextColumn::make('effective_school_year')->label('Curriculum year')->sortable(),
                TextColumn::make('subjects_count')->label('Subjects')->alignCenter(),
                TextColumn::make('is_active')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Open' : 'Closed')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('program_id')->label('Course / Strand')->relationship('program', 'code')->searchable()->preload(),
            ])
            ->recordActions([$this->copyAction(), $this->deleteAction()]);
    }

    /** Copy: a new curriculum year of the same course / strand with every subject and prerequisite. */
    private function copyAction(): Action
    {
        return Action::make('copy')
            ->label('Copy')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->visible(fn () => self::canChange())
            ->modalHeading(fn (Curriculum $record) => "Copy {$record->code}")
            ->modalDescription('Copies every subject and prerequisite into a new curriculum year. Students on this curriculum stay on it.')
            ->fillForm(fn () => ['year_from' => now()->year, 'year_to' => now()->year + 1, 'close_old' => false])
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('year_from')->label('Curriculum year')->numeric()->required()->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('year_to', (int) $state + 1) : null),
                    TextInput::make('year_to')->label('to')->numeric()->required()->gt('year_from'),
                ]),
                TextInput::make('reference')->label('CHED / DepEd reference')->maxLength(255),
                TextInput::make('code')->maxLength(30)->placeholder('Automatic'),
                TextInput::make('name')->maxLength(255)->placeholder('Automatic'),
                Toggle::make('close_old')->label('Close the copied curriculum to new students'),
            ])
            ->action(function (Curriculum $record, array $data, Action $action): void {
                abort_unless(self::canChange(), 403);
                try {
                    $data = CurriculumResource::prepareForSave([
                        ...$data,
                        'program_id' => $record->program_id,
                        'department' => $record->department,
                        'major' => $record->major,
                        'class_schedule' => $record->class_schedule->value,
                    ]);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Not copied')->body(collect($e->errors())->flatten()->first())->send();
                    $action->halt();
                }
                $copy = app(CurriculumService::class)->duplicate($record, $data, (bool) $data['close_old']);
                Notification::make()->success()->title("{$copy->code} created with {$copy->subjects()->count()} subjects")->send();
            });
    }

    /** Delete: only a curriculum nobody uses yet. */
    private function deleteAction(): Action
    {
        return Action::make('delete')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn () => self::canChange())
            ->requiresConfirmation()
            ->modalHeading(fn (Curriculum $record) => "Delete {$record->code}?")
            ->modalDescription('Only a curriculum that no student, enrollment or class schedule uses can be deleted. It is kept in the audit log.')
            ->action(function (Curriculum $record): void {
                abort_unless(self::canChange(), 403);
                try {
                    app(CurriculumService::class)->delete($record);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Not deleted')->body(collect($e->errors())->flatten()->first())->send();

                    return;
                }
                Notification::make()->success()->title("{$record->code} deleted")->send();
            });
    }
}
