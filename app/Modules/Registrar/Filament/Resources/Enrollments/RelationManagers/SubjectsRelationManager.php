<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\GradingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The student's subject load for this enrollment, with period grades and final grade. */
class SubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    protected static ?string $title = 'Subjects & grades';

    public function isReadOnly(): bool
    {
        return false;
    }

    private function enrollment(): Enrollment
    {
        return $this->getOwnerRecord();
    }

    public function table(Table $table): Table
    {
        $department = $this->enrollment()->gradeLevel->department;
        $grading = app(GradingService::class);
        $decimals = $department->usesPointScale() ? 2 : 0;

        $periodColumns = collect($grading->periods($department))
            ->map(fn (string $label, string $period) => TextColumn::make("period_{$period}")
                ->label($label)
                ->alignCenter()
                ->state(fn (EnrollmentSubject $record) => $record->gradeFor($period)?->grade)
                ->numeric($decimals)
                ->placeholder('-'))
            ->values()
            ->all();

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['subject', 'grades']))
            ->paginated(false)
            ->columns([
                TextColumn::make('subject.code')->label('Code'),
                TextColumn::make('subject.name')->label('Subject')->wrap(),
                TextColumn::make('subject.units')->label('Units')->visible($department->usesPointScale()),
                ...$periodColumns,
                TextColumn::make('final_grade')->label('Final grade')->alignCenter()->numeric($decimals)->weight('bold')->placeholder('-'),
                TextColumn::make('remark')->badge()->placeholder('-'),
            ])
            ->headerActions([
                Action::make('addSubject')
                    ->label('Add subject')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn () => auth()->user()->can('update', $this->enrollment()))
                    ->schema([
                        Select::make('subject_id')
                            ->label('Subject')
                            ->searchable()
                            ->required()
                            ->options(fn () => Subject::query()
                                ->where('department', $department)
                                ->where('is_active', true)
                                ->whereNotIn('id', $this->enrollment()->subjects()->pluck('subject_id'))
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])),
                    ])
                    ->action(fn (array $data) => app(EnrollmentService::class)
                        ->addSubject($this->enrollment(), Subject::query()->findOrFail($data['subject_id']))),
            ])
            ->recordActions([
                Action::make('markIncomplete')
                    ->label('Mark INC')
                    ->color('warning')
                    ->visible(fn (EnrollmentSubject $record) => auth()->user()->can('registrar.grades')
                        && ! in_array($record->remark, [SubjectRemark::Dropped, SubjectRemark::Incomplete], true))
                    ->requiresConfirmation()
                    ->action(fn (EnrollmentSubject $record) => $grading->markIncomplete($record)),
                Action::make('drop')
                    ->label('Drop')
                    ->color('danger')
                    ->visible(fn (EnrollmentSubject $record) => auth()->user()->can('update', $this->enrollment())
                        && $record->remark !== SubjectRemark::Dropped)
                    ->requiresConfirmation()
                    ->modalDescription('The subject stays on the record marked DRP.')
                    ->action(fn (EnrollmentSubject $record) => app(EnrollmentService::class)
                        ->dropSubject($this->enrollment(), $record->subject)),
            ]);
    }
}
