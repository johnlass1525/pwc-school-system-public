<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Models\AccreditedSchool;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Registrar > Subject Accreditation > Schools Accredited: the schools whose subjects are credited here (transferees,
 * cross-enrolees), with address, type and accreditation. Their names are suggested when typing a school on Entrance
 * Data, Cross-Enrolee Grade Encoding and Subject Units Creditation. Changing the list needs registrar.setup.
 */
class SchoolsAccredited extends RegistrarReport
{
    protected static ?string $title = 'Schools Accredited';

    protected static ?string $slug = 'subject-accreditation/schools';

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AccreditedSchool::query())
            ->heading('Accredited schools')
            ->defaultSort('name')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No accredited schools yet')
            ->columns([
                TextColumn::make('name')->label('School')->searchable()->sortable()->wrap(),
                TextColumn::make('address')->placeholder('-')->wrap()->searchable(),
                TextColumn::make('school_type')->label('Type')->badge()->color('gray')->placeholder('-')
                    ->formatStateUsing(fn (?string $state) => AccreditedSchool::TYPES[$state] ?? $state),
                TextColumn::make('accreditation')->placeholder('-')->wrap(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('school_type')->label('Type')->options(AccreditedSchool::TYPES),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add school')->model(AccreditedSchool::class)->schema($this->fields())
                    ->visible(fn () => static::canChange()),
            ])
            ->recordActions([
                EditAction::make()->schema($this->fields())->visible(fn () => static::canChange()),
                DeleteAction::make()->label('Remove')->visible(fn () => static::canChange()),
            ]);
    }

    /** @return list<Component> */
    private function fields(): array
    {
        return [
            TextInput::make('name')->label('School')->required()->maxLength(255),
            TextInput::make('address')->maxLength(255),
            Grid::make(2)->schema([
                Select::make('school_type')->label('Type')->options(AccreditedSchool::TYPES),
                TextInput::make('accreditation')->placeholder('e.g. CHED recognized, PAASCU Level II')->maxLength(255),
            ]),
            Toggle::make('is_active')->label('Active')->default(true),
        ];
    }
}
