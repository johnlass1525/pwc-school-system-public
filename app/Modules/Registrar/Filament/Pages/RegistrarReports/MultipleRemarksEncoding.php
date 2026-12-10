<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Registrar > TOR Encoding > Multiple Remarks Encoding: the remarks printed at the end of students' transcripts of
 * records (e.g. "Graduated with the degree of ... on ... per CHED Special Order No. ..."). Set them for many students
 * at once (replace or add a line) or edit one; an empty remark removes it. Audited.
 */
class MultipleRemarksEncoding extends RegistrarReport
{
    protected static ?string $title = 'Multiple Remarks Encoding';

    protected static ?string $slug = 'tor-encoding/remarks';

    public function table(Table $table): Table
    {
        return $table
            ->query(Student::query()->with(['program', 'gradeLevel', 'transcriptRemark'])->whereHas('enrollments'))
            ->heading('Transcript remarks')
            ->defaultSort('last_name')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable(),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('status')->badge(),
                TextColumn::make('transcriptRemark.remarks')->label('TOR remarks')->placeholder('-')->wrap()->limit(160),
            ])
            ->filters([
                static::programFilter(),
                static::levelFilter(),
                SelectFilter::make('status')->options(StudentStatus::class),
                TernaryFilter::make('has_remarks')->label('Has TOR remarks')
                    ->queries(true: fn (Builder $query) => $query->whereHas('transcriptRemark'), false: fn (Builder $query) => $query->whereDoesntHave('transcriptRemark')),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit remarks')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => static::canChange())
                    ->fillForm(fn (Student $record) => ['remarks' => $record->transcriptRemark?->remarks])
                    ->schema([Textarea::make('remarks')->label('TOR remarks')->rows(4)->maxLength(2000)])
                    ->action(function (Student $record, array $data) {
                        abort_unless(static::canChange(), 403);
                        $this->setRemarks($record, $data['remarks'] ?? null, 'replace');
                        Notification::make()->success()->title('TOR remarks saved')->body($record->full_name)->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('setRemarks')->label('Set TOR remarks')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => static::canChange())
                    ->schema([
                        Textarea::make('remarks')->label('TOR remarks')->required()->rows(4)->maxLength(2000),
                        Radio::make('mode')->label('Existing remarks')->default('replace')->required()
                            ->options(['replace' => 'Replace them', 'append' => 'Add this as a new line']),
                    ])
                    ->action(function (Collection $records, array $data) {
                        abort_unless(static::canChange(), 403);
                        $records->each(fn (Student $student) => $this->setRemarks($student, $data['remarks'], $data['mode']));
                        Notification::make()->success()->title("TOR remarks set for {$records->count()} student(s)")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    private function setRemarks(Student $student, ?string $remarks, string $mode): void
    {
        $remarks = trim((string) $remarks);
        $current = $student->transcriptRemark()->first();
        if ($mode === 'append' && $current) {
            $remarks = trim($current->remarks."\n".$remarks);
        }
        if ($remarks === '') {
            $current?->delete();

            return;
        }
        $student->transcriptRemark()->updateOrCreate([], ['remarks' => $remarks, 'updated_by' => auth()->id()]);
    }
}
