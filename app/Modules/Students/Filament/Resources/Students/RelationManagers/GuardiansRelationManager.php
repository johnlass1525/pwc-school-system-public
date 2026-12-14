<?php

namespace App\Modules\Students\Filament\Resources\Students\RelationManagers;

use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use Filament\Actions\AttachAction;
use Filament\Actions\CreateAction;
use Filament\Actions\DetachAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GuardiansRelationManager extends RelationManager
{
    protected static string $relationship = 'guardians';

    protected static ?string $title = 'Parents / guardians';

    /** Guardians can be managed straight from the student profile, not only the edit page. */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('last_name')->required()->maxLength(100),
                TextInput::make('first_name')->required()->maxLength(100),
                TextInput::make('middle_name')->maxLength(100),
                TextInput::make('occupation')->maxLength(100),
                TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('address')->maxLength(255)->columnSpanFull(),
                ...self::pivotFields(),
            ]);
    }

    /** @return array<int, Component> */
    private static function pivotFields(): array
    {
        return [
            Select::make('relationship')
                ->options(GuardianRelationship::class)
                ->required(),
            Toggle::make('is_primary')
                ->label('Primary contact')
                ->inline(false),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('last_name')
            ->columns([
                TextColumn::make('full_name')->label('Name'),
                TextColumn::make('relationship')->badge()->color('gray'),
                IconColumn::make('is_primary')->label('Primary')->boolean(),
                TextColumn::make('contact_no')->label('Contact no.'),
                TextColumn::make('occupation')->toggleable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add new')
                    ->after(fn (Guardian $record, array $data) => $this->afterSaved($record, $data)),
                AttachAction::make()
                    ->label('Link existing')
                    ->recordTitle(fn (Guardian $record) => "{$record->full_name} ({$record->contact_no})")
                    ->recordSelectSearchColumns(['last_name', 'first_name', 'contact_no'])
                    ->preloadRecordSelect()
                    ->schema(fn (AttachAction $action) => [
                        $action->getRecordSelect(),
                        ...self::pivotFields(),
                    ])
                    ->after(fn (array $data) => $this->afterSaved(Guardian::query()->find($data['recordId']), $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->after(fn (Guardian $record, array $data) => $this->afterSaved($record, $data)),
                DetachAction::make()->label('Unlink'),
            ]);
    }

    /** Keep only one primary guardian per student. */
    private function afterSaved(?Guardian $guardian, array $data): void
    {
        if (! $guardian || empty($data['is_primary'])) {
            return;
        }

        /** @var Student $student */
        $student = $this->getOwnerRecord();
        app(StudentService::class)->setPrimaryGuardian($student, $guardian);
    }
}
