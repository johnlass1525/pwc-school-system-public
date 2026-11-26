<?php

namespace App\Modules\Registrar\Filament\Resources\Curricula\RelationManagers;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Subject;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** The curriculum's subjects by year level and semester. */
class ProspectusRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    protected static ?string $title = 'Prospectus';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function curriculum(): Curriculum
    {
        return $this->getOwnerRecord();
    }

    public function form(Schema $schema): Schema
    {
        $department = $this->curriculum()->program->department;

        return $schema->columns(2)->components([
            Select::make('grade_level_id')
                ->label('Year level')
                ->options(GradeLevel::query()->where('department', $department)->orderBy('sort_order')->pluck('name', 'id'))
                ->required(),
            Select::make('term_type')
                ->label('Semester')
                ->options(collect(TermType::cases())
                    ->filter(fn (TermType $t) => $department->acceptsTerm($t))
                    ->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()]))
                ->default(TermType::FirstSemester->value)
                ->required(),
            Select::make('subject_id')
                ->label('Subject')
                ->options(Subject::query()->where('department', $department)->where('is_active', true)->orderBy('code')->get()
                    ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name} ({$s->units} units)"]))
                ->searchable()
                ->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('curriculum_id', $this->curriculum()->id))
                ->validationMessages(['unique' => 'This subject is already in the curriculum.'])
                ->helperText('Missing a subject? Add it under Registrar setup → Subjects.'),
            TextInput::make('sort_order')->numeric()->default(0),
        ]);
    }

    public function table(Table $table): Table
    {
        $termOrder = fn (CurriculumSubject $row) => $row->gradeLevel->sort_order * 10 + match ($row->term_type) {
            TermType::FirstSemester => 1, TermType::SecondSemester => 2, TermType::Summer => 3, default => 0,
        };

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'gradeLevel'])
                ->join('grade_levels', 'grade_levels.id', '=', 'curriculum_subjects.grade_level_id')
                ->select('curriculum_subjects.*')
                ->orderBy('grade_levels.sort_order')
                ->orderByRaw("case curriculum_subjects.term_type when 'first_semester' then 1 when 'second_semester' then 2 when 'summer' then 3 else 0 end")
                ->orderBy('curriculum_subjects.sort_order'))
            ->defaultGroup(
                Group::make('term_group')
                    ->label('')
                    ->getKeyFromRecordUsing(fn (CurriculumSubject $record) => (string) $termOrder($record))
                    ->getTitleFromRecordUsing(fn (CurriculumSubject $record) => "{$record->gradeLevel->name} · {$record->term_type->getLabel()}")
                    ->orderQueryUsing(fn ($query) => $query)
                    ->scopeQueryByKeyUsing(fn ($query) => $query)
            )
            ->groupingSettingsHidden()
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Code')->weight('bold'),
                TextColumn::make('subject.name')->label('Descriptive title')->wrap(),
                TextColumn::make('subject.units')->label('Units')->numeric(1),
            ])
            ->headerActions([CreateAction::make()->label('Add subject')])
            ->recordActions([EditAction::make(), DeleteAction::make()->label('Remove')])
            ->emptyStateHeading('No subjects yet')
            ->emptyStateDescription('Add the subjects per year level and semester, as listed in the CHED/DepEd issuance.');
    }
}
