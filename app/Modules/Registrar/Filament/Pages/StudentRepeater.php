<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\StudentRepeats;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class StudentRepeater extends Page implements HasTable
{
    use InteractsWithTable;
    use PicksStudentEnrollment;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Student Repeater';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->form->fill($this->pickerDefaults());
    }

    protected function pickerEnrollmentStatuses(): array
    {
        return [EnrollmentStatus::Enrolled, EnrollmentStatus::Completed];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),
            Section::make('Student')->columnSpanFull()->visible(fn (): bool => $this->enrollment() !== null)
                ->schema(fn (): array => $this->studentEntries()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            EmbeddedTable::make()->visible(fn (): bool => $this->enrollment() !== null),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => EnrollmentSubject::query()->with(['subject', 'repeatMarker'])
            ->where('enrollment_id', $this->enrollment()?->id))
            ->columns([
                TextColumn::make('subject.code')->label('Subject code')->searchable(),
                TextColumn::make('subject.name')->label('Subject title')->searchable()->wrap(),
                TextColumn::make('previous_term')->label('Prior attempt')
                    ->state(fn (EnrollmentSubject $record): ?string => $this->priorAttempt($record)?->enrollment->term->name)->placeholder('—'),
                TextColumn::make('previous_result')->label('Prior result')->badge()
                    ->state(fn (EnrollmentSubject $record) => $this->priorAttempt($record)?->remark)->placeholder('—'),
                TextColumn::make('repeat_status')->label('Repeat status')->badge()->color('warning')
                    ->state(fn (EnrollmentSubject $record): ?string => match (true) {
                        $record->isDropped() => null,
                        $record->repeat_reason !== null => 'Recorded repeat',
                        app(StudentRepeats::class)->isRepeat($this->priorAttempt($record)) => 'Repeat from history',
                        default => null,
                    })->placeholder('—'),
                TextColumn::make('repeat_reason')->label('Reason')->wrap()->placeholder('—'),
                TextColumn::make('repeatMarker.name')->label('Recorded by')->placeholder('—')->toggleable(),
                TextColumn::make('repeat_marked_at')->label('Recorded on')->dateTime()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('recordRepeat')->label(fn (EnrollmentSubject $record): string => $record->repeat_reason === null ? 'Mark repeat' : 'Edit repeat')
                    ->visible(fn (EnrollmentSubject $record): bool => $this->canMark($record))
                    ->fillForm(fn (EnrollmentSubject $record): array => ['reason' => $record->repeat_reason])
                    ->schema([Textarea::make('reason')->trim()->required()->maxLength(255)])
                    ->action(fn (EnrollmentSubject $record, array $data, Action $action) => $this->saveDesignation($record, $data['reason'], $action)),
                Action::make('clearRepeat')->label('Clear designation')->color('gray')->requiresConfirmation()
                    ->visible(fn (EnrollmentSubject $record): bool => $record->repeat_reason !== null && $this->canMark($record))
                    ->action(fn (EnrollmentSubject $record, Action $action) => $this->saveDesignation($record, null, $action)),
            ])
            ->emptyStateHeading('No subjects in this enrollment');
    }

    private function priorAttempt(EnrollmentSubject $record): ?EnrollmentSubject
    {
        $enrollment = $this->enrollment();

        return $enrollment ? $this->remember('repeat-history', fn () => app(StudentRepeats::class)->priorAttempts($enrollment))->get($record->subject_id) : null;
    }

    private function canMark(EnrollmentSubject $record): bool
    {
        return $this->enrollment()?->status === EnrollmentStatus::Enrolled && ! $record->isDropped();
    }

    private function saveDesignation(EnrollmentSubject $record, ?string $reason, Action $action): void
    {
        abort_unless(static::canAccess(), 403);
        $enrollment = $this->enrollment();
        abort_if($enrollment === null, 404);

        try {
            app(StudentRepeats::class)->record($enrollment, $record, auth()->user(), $reason);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Unable to save designation')
                ->body($exception->validator->errors()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($reason === null ? 'Repeat designation cleared' : 'Repeat designation saved')->send();
    }
}
