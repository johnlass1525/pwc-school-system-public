<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section as SectionModel;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Change of Subjects > Change Schedule: take a subject on the load in another section that offers it. */
class ChangeSchedule extends ChangeOfSubjectsPage
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Change Schedule';

    protected static ?string $title = 'Change of subjects: change schedule';

    protected static ?string $slug = 'change-schedule';

    protected function blankFields(): array
    {
        return ['line_id' => null, 'section_id' => null, 'reason' => null, 'approved_on' => today()->toDateString()];
    }

    private function line(Get $get): ?EnrollmentSubject
    {
        $e = $this->enrollment();

        return $e && $get('line_id') ? $e->subjects()->with(['subject', 'enrollment'])->find($get('line_id')) : null;
    }

    public function form(Schema $schema): Schema
    {
        $service = app(ChangeOfSubjectsService::class);

        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),
            ...$this->studentAndLoad(),
            Section::make('Change schedule')->columnSpanFull()->columns(['default' => 1, 'md' => 2])
                ->visible(fn () => $this->enrollment() !== null)
                ->schema([
                    // Click a subject to choose its new section on a popup.
                    Hidden::make('section_id'),
                    ViewField::make('line_id')->label('Subject')
                        ->view('registrar::pick-list')
                        ->viewData(fn (Get $get) => $this->subjectList($get))
                        ->required()
                        ->validationMessages(['required' => 'Click a subject and choose its new section.'])
                        ->columnSpanFull(),
                    Text::make(fn (Get $get) => ($line = $this->line($get)) && $get('section_id')
                        && ($clash = $service->conflicts($this->enrollment(), $line->subject, (int) $get('section_id')))
                        ? 'Schedule conflict with '.implode(', ', $clash).'.' : '')
                        ->color('danger')->columnSpanFull(),
                    Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(255)->rows(2),
                    DatePicker::make('approved_on')->label('Date approved')->maxDate(today()),
                ]),
        ]);
    }

    /** @return array<string, mixed> data of the clickable subject list (registrar::pick-list) */
    private function subjectList(Get $get): array
    {
        $e = $this->enrollment();
        $service = app(ChangeOfSubjectsService::class);
        $rows = collect($this->loadData()['rows']);
        $others = $e ? $this->remember('others', fn () => $e->subjects()->with('subject')->get()->mapWithKeys(fn (EnrollmentSubject $l) => [$l->id => $service
            ->sectionChoices($e->term_id, $l->subject_id, null)->reject(fn ($c) => $c['section']->id === $l->effectiveSectionId())->count()])) : collect();
        $line = $this->line($get);
        $section = $get('section_id') ? SectionModel::query()->find($get('section_id')) : null;

        return [
            'headers' => ['Subject', 'Title', 'Section', 'Schedule', 'Room', 'Other sections'],
            'rows' => $rows->map(fn ($r) => ['id' => $r['id'], 'cells' => [$r['code'], $r['title'], $r['section'], $r['schedule'], $r['room'], (string) ($others[$r['id']] ?? 0)]])->all(),
            'action' => 'chooseSection', 'argument' => 'line', 'button' => 'Choose section',
            'chosen' => $line?->id,
            'chosenText' => $line ? $line->subject->code.($section ? " to {$section->name}" : '') : null,
            'chosenNote' => $line && $section ? $service->schedules($e, $line->subject, $section->id)->map(fn ($m) => trim($m->schedule_text.($m->room ? ' · '.$m->room->code : '')))->implode(' / ') : null,
            'clear' => 'clearChosen',
            'empty' => 'No subjects on the load.',
        ];
    }

    /**
     * Popup on clicking a subject: the other sections that schedule it this semester, with days, time, room, instructor
     * and seats. Full sections and those clashing with the student's other classes can't be picked.
     */
    public function chooseSectionAction(): Action
    {
        $choices = function (array $arguments) {
            $e = $this->enrollment();
            $line = $e?->subjects()->with('subject')->find($arguments['line'] ?? 0);
            if (! $line) {
                return collect();
            }
            $service = app(ChangeOfSubjectsService::class);

            return $this->remember('choices:'.$line->id, fn () => $service->sectionChoices($e->term_id, $line->subject, null)
                ->reject(fn ($c) => $c['section']->id === $line->effectiveSectionId())
                ->map(fn (array $c) => ['section' => $c['section']] + ChangeOfSubjectsService::describeChoice($c, $service->conflicts($e, $line->subject, $c['section']->id)))
                ->values());
        };

        return Action::make('chooseSection')
            ->modalHeading(fn (array $arguments) => ($l = $this->enrollment()?->subjects()->with('subject')->find($arguments['line'] ?? 0)) ? "{$l->subject->code} - {$l->subject->name}" : 'Choose section')
            ->modalDescription('Choose the new section the student takes this subject in.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Select')
            ->fillForm(fn (array $arguments) => ['section_id' => (int) ($this->data['line_id'] ?? 0) === (int) ($arguments['line'] ?? 0) ? ($this->data['section_id'] ?? null) : null])
            ->schema(fn (array $arguments) => [
                Radio::make('section_id')
                    ->label('Section and schedule')
                    ->options(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['label']])->all())
                    ->descriptions(fn () => $choices($arguments)->mapWithKeys(fn ($c) => [$c['section']->id => $c['description']])->all())
                    ->disableOptionWhen(fn (string $value) => (bool) ($choices($arguments)->first(fn ($c) => (string) $c['section']->id === $value)['blocked'] ?? false))
                    ->required()
                    ->visible(fn () => $choices($arguments)->isNotEmpty()),
                Text::make('No other section schedules this subject this semester.')->visible(fn () => $choices($arguments)->isEmpty()),
            ])
            ->action(function (array $data, array $arguments, Action $action) {
                if (empty($data['section_id'])) {
                    Notification::make()->warning()->title('No other section to choose')->send();
                    $action->halt();
                }
                $this->data['line_id'] = (int) $arguments['line'];
                $this->data['section_id'] = (int) $data['section_id'];
            });
    }

    public function clearChosen(): void
    {
        $this->data['line_id'] = null;
        $this->data['section_id'] = null;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('change')
                ->footer([Actions::make([
                    Action::make('change')->label('Change schedule')->icon(Heroicon::OutlinedArrowsRightLeft)->submit('change')
                        ->visible(fn () => $this->enrollment() !== null),
                ])]),
        ]);
    }

    public function change(ChangeOfSubjectsService $service): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $line = $this->enrollment()?->subjects()->with(['subject', 'enrollment'])->findOrFail($data['line_id']);

        try {
            $line = $service->changeSchedule($line, SectionModel::query()->findOrFail($data['section_id']), $data['reason'], $data['approved_on'] ?? null);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        Notification::make()->success()->title("{$line->subject->code} moved to ".SectionModel::query()->find($data['section_id'])?->name)->send();
        $this->afterPick();
    }
}
