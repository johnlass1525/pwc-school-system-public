<?php

namespace App\Modules\Registrar\Filament\Pages\Curriculum;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Subject;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Curriculum > Subjects Without Credit Unit (old system's page): subjects with no units (0 lecture and laboratory
 * units), such as non-credit or co-curricular subjects, or College subjects whose units are not set yet. Edit them on
 * Subject Maintenance.
 */
class SubjectsWithoutCreditUnit extends CurriculumPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Subjects Without Credit Unit';

    protected static ?string $title = 'Subjects Without Credit Unit';

    protected static ?string $slug = 'curriculum/subjects-without-credit-unit';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Subject::query()->where(fn ($q) => $q->whereNull('units')->orWhere('units', 0)))
            ->heading('Subjects with no credit units')
            ->description('Lecture and laboratory units are both 0. Set the units on Subject Maintenance (Edit) if the subject should carry credit.')
            ->defaultSort('code')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(15)
            ->columns([
                TextColumn::make('code')->label('Subject Code')->searchable()->sortable(),
                TextColumn::make('name')->label('Subject Name')->searchable()->sortable()->wrap(),
                TextColumn::make('department')->badge()->color('gray'),
                TextColumn::make('category')->label('Subject Category')->placeholder('-'),
                TextColumn::make('subject_group')->label('Subject Group')->placeholder('-')->wrap(),
                TextColumn::make('lec_lab_hours')->label('Lec/Lab hours')
                    ->state(fn (Subject $record) => number_format((float) $record->lec_hours, 1).'/'.number_format((float) $record->lab_hours, 1)),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
            ])
            ->headerActions([
                Action::make('subjectMaintenance')->label('Open Subject Maintenance')->icon(Heroicon::OutlinedBookOpen)->color('gray')
                    ->visible(fn () => SubjectResource::canViewAny())
                    ->url(fn () => SubjectResource::getUrl('index')),
            ]);
    }
}
