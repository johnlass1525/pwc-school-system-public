<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Models\Graduation;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\CriticalInfoService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/**
 * Registrar > Second Course Info Mgmt: students whose entry status is Second courser, with their first course (the
 * previous course and school, and any earlier graduation here) and the course they take now. Edit changes the first
 * course details: they are part of the school record, so the change needs a reason and is logged.
 */
class SecondCourseInfo extends RegistrarReport
{
    protected static ?string $title = 'Second Course Info Management';

    protected static ?string $slug = 'second-course-info';

    public function table(Table $table): Table
    {
        return $table
            ->query(Student::query()->with(['program', 'gradeLevel', 'graduations.program'])->where('entry_status', EntryStatus::SecondCourser->value))
            ->heading('Second coursers')
            ->description('Students whose entry status is Second courser. Set it on Admission > Change critical info.')
            ->defaultSort('last_name')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No second coursers')
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable()->sortable(),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name', 'middle_name'])->sortable(['last_name', 'first_name']),
                TextColumn::make('previous_course')->label('First course')->placeholder('-')->wrap(),
                TextColumn::make('last_school')->label('School of first course')->placeholder('-')->wrap()
                    ->description(fn (Student $record) => $record->last_school_year),
                TextColumn::make('graduated_here')->label('Graduated here')->placeholder('-')->wrap()
                    ->state(fn (Student $record) => $record->graduations->map(fn (Graduation $g) => ($g->program?->code ?? 'Course').' ('.$g->graduated_on->format('M j, Y').')')->implode(', ') ?: null),
                TextColumn::make('program.code')->label('Second course')->placeholder('-')
                    ->description(fn (Student $record) => $record->gradeLevel?->name),
            ])
            ->filters([static::programFilter()])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => static::canChange())
                    ->modalHeading(fn (Student $record) => "First course of {$record->full_name}")
                    ->fillForm(fn (Student $record) => $record->only(['previous_course', 'last_school', 'last_school_year']))
                    ->schema([
                        TextInput::make('previous_course')->label('First course')->maxLength(255),
                        Grid::make(2)->schema([
                            TextInput::make('last_school')->label('School of first course')->maxLength(255),
                            TextInput::make('last_school_year')->label('S.Y. last attended')->placeholder('2020-2021')->maxLength(20),
                        ]),
                        TextInput::make('reason')->label('Reason for the change')->required()->maxLength(255)
                            ->helperText('These are part of the school record; the change is logged.'),
                    ])
                    ->action(function (Student $record, array $data, Action $action) {
                        abort_unless(static::canChange(), 403);
                        try {
                            app(CriticalInfoService::class)->changeEntryInfo($record, [
                                'admitted_on' => $record->admitted_on?->toDateString(), 'entry_term_id' => $record->entry_term_id,
                                'public_school' => $record->public_school, 'entry_remarks' => $record->entry_remarks,
                                'previous_course' => $data['previous_course'] ?? null, 'last_school' => $data['last_school'] ?? null,
                                'last_school_year' => $data['last_school_year'] ?? null,
                            ], $data['reason']);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('First course saved')->body($record->full_name)->send();
                    }),
            ]);
    }
}
