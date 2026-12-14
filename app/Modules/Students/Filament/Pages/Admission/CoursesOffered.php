<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use BackedEnum;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Admission > Courses Offered: the list of courses and strands the school offers (read only; kept on Courses & Strands). */
class CoursesOffered extends AdmissionPage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Courses Offered';

    protected static ?string $title = 'Courses Offered';

    protected static ?string $slug = 'admission/courses-offered';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Program::query()->withCount('curricula'))
            ->heading('Courses and strands offered')
            ->defaultSort('code')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('code')->label('Code')->searchable()->sortable(),
                TextColumn::make('name')->label('Course / strand')->searchable()->sortable()->wrap(),
                TextColumn::make('major')->placeholder('-')->searchable()->wrap(),
                TextColumn::make('department')->badge()->color('gray')->sortable(),
                TextColumn::make('class_schedule')->label('Class')->badge()->placeholder('-'),
                TextColumn::make('curricula_count')->label('Curricula')->alignEnd(),
                IconColumn::make('is_active')->label('Offered')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
                TernaryFilter::make('is_active')->label('Offered')->default(true),
            ]);
    }
}
