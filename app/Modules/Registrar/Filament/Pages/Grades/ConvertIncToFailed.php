<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\GradeSheetService;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Grades > Convert INC to Failed Grade: INC subjects not completed within the deadline (grading.inc_deadline_months
 * after the term ended) become a failing grade (5.00, or the lowest percentage), logged as a grade modification.
 */
class ConvertIncToFailed extends GradesPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 80;

    protected static ?string $navigationLabel = 'Convert INC to Failed Grade';

    protected static ?string $title = 'Convert INC to Failed Grade';

    protected static ?string $slug = 'grades/convert-inc';

    protected static array $permissions = ['registrar.verify_grades'];

    public function getSubheading(): ?string
    {
        $months = (int) config('grading.inc_deadline_months', 12);

        return "INC subjects not completed {$months} month(s) after their semester ended. Tick them and convert to a failing grade.";
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => app(GradeSheetService::class)->overdueIncompletes()
                ->with(['enrollment.student', 'enrollment.term.schoolYear', 'enrollment.gradeLevel', 'enrollment.program', 'subject']))
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('student')->label('Name')->state(fn (EnrollmentSubject $record) => $record->enrollment->student->full_name),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level')
                    ->description(fn (EnrollmentSubject $record) => $record->enrollment->program?->code),
                TextColumn::make('subject.code')->label('Subject')->description(fn (EnrollmentSubject $record) => $record->subject->name)->searchable(),
                TextColumn::make('term')->label('School year / semester')->state(fn (EnrollmentSubject $record) => $record->enrollment->term->name),
                TextColumn::make('deadline')->label('Deadline')->state(fn (EnrollmentSubject $record) => ($record->enrollment->term->ends_on ?? $record->enrollment->term->schoolYear->ends_on)
                    ?->copy()->addMonths((int) config('grading.inc_deadline_months', 12)))->date('M j, Y'),
            ])
            ->toolbarActions([
                BulkAction::make('convert')
                    ->label('Convert to failed grade')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->modalDescription('The INC becomes a failing final grade (5.00, or the lowest percentage). Each change is logged under Grade Modification.')
                    ->schema([TextInput::make('reason')->default('INC not completed within the deadline')->required()->maxLength(255)])
                    ->action(function (Collection $records, array $data) {
                        abort_unless(auth()->user()?->can('registrar.verify_grades'), 403);
                        foreach ($records as $line) {
                            app(GradeSheetService::class)->convertIncomplete($line, $data['reason'], auth()->user());
                        }
                        Notification::make()->success()->title("{$records->count()} INC converted to a failing grade")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('No overdue INC')
            ->emptyStateDescription('Every INC is still within its completion period.');
    }
}
