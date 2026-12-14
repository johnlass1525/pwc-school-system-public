<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Models\AccreditedSchool;
use BackedEnum;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Admission > Accredited Schools List: the accredited schools (read only; kept on Registrar > Schools Accredited). */
class AccreditedSchoolsList extends AdmissionPage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Accredited Schools List';

    protected static ?string $title = 'Accredited Schools List';

    protected static ?string $slug = 'admission/accredited-schools';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AccreditedSchool::query()->where('is_active', true))
            ->heading('Accredited schools')
            ->defaultSort('name')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->emptyStateHeading('No accredited schools yet')
            ->columns([
                TextColumn::make('name')->label('School')->searchable()->sortable()->wrap(),
                TextColumn::make('address')->placeholder('-')->searchable()->wrap(),
                TextColumn::make('school_type')->label('Type')->badge()->color('gray')->placeholder('-')
                    ->formatStateUsing(fn (?string $state) => AccreditedSchool::TYPES[$state] ?? $state),
                TextColumn::make('accreditation')->placeholder('-')->wrap(),
            ])
            ->filters([
                SelectFilter::make('school_type')->label('Type')->options(AccreditedSchool::TYPES),
            ]);
    }
}
