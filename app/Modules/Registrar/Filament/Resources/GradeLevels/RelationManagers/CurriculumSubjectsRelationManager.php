<?php

namespace App\Modules\Registrar\Filament\Resources\GradeLevels\RelationManagers;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/**
 * The subjects a grade level takes. Enrollment copies these onto the student's load.
 * For Senior High / College, rows without a program apply to every program (core subjects).
 */
class CurriculumSubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'curriculumSubjects';

    protected static ?string $title = 'Curriculum';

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
                Select::make('term_type')
                    ->label('Term')
                    ->options(collect(TermType::cases())
                        ->filter(fn (TermType $t) => $department->acceptsTerm($t))
                        ->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()]))
                    ->default($department->enrollsPerSemester() ? TermType::FirstSemester->value : TermType::FullYear->value)
                    ->required(),
                Select::make('program_id')
                    ->label($department === Department::SeniorHigh ? 'Strand' : 'Program')
                    ->placeholder('All (core subject)')
                    ->options(Program::query()->where('department', $department)->where('is_active', true)->pluck('code', 'id'))
                    ->visible($department->requiresProgram()),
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
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'program']))
            ->defaultSort('sort_order')
            ->defaultGroup(Group::make('term_type')->getTitleFromRecordUsing(fn ($record) => $record->term_type->getLabel()))
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Code'),
                TextColumn::make('subject.name')->label('Subject'),
                TextColumn::make('subject.units')->label('Units')->visible($this->level()->department->requiresProgram()),
                TextColumn::make('program.code')->label('Program')->placeholder('All')
                    ->visible($this->level()->department->requiresProgram()),
            ])
            ->headerActions([
                CreateAction::make()->label('Add subject'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->label('Remove'),
            ]);
    }
}
