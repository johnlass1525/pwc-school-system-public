<?php

namespace App\Modules\Registrar\Filament\Resources\GradeLevels\RelationManagers;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Subjects of a Nursery to Grade 10 grade level. Enrollment copies these onto the student's load.
 * Senior High and College use versioned curricula instead (Registrar setup → Curricula).
 */
class CurriculumSubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'curriculumSubjects';

    protected static ?string $title = 'Subjects';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var GradeLevel $ownerRecord */
        return ! $ownerRecord->department->requiresProgram();
    }

    private function level(): GradeLevel
    {
        return $this->getOwnerRecord();
    }

    public function form(Schema $schema): Schema
    {
        $department = $this->level()->department;

        return $schema
            ->columns(2)
            ->components([
                Select::make('subject_id')
                    ->label('Subject')
                    ->options(Subject::query()->where('department', $department)->where('is_active', true)
                        ->orderBy('code')->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                    ->searchable()
                    ->required(),
                TextInput::make('sort_order')->numeric()->default(0),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->whereNull('curriculum_id')->with('subject'))
            ->defaultSort('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Code'),
                TextColumn::make('subject.name')->label('Subject'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add subject')
                    ->mutateDataUsing(fn (array $data) => [...$data, 'term_type' => TermType::FullYear->value]),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->label('Remove'),
            ]);
    }
}
