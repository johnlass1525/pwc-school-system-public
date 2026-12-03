<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section as SectionModel;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
                    Select::make('line_id')->label('Subject')
                        ->options(fn () => collect($this->loadData()['rows'])->mapWithKeys(fn ($r) => [$r['id'] => "{$r['code']} - {$r['title']} ({$r['section']}: {$r['schedule']})"])->all())
                        ->required()->live()
                        ->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
                    Select::make('section_id')->label('New section (schedule)')
                        ->options(fn (Get $get) => ($line = $this->line($get))
                            ? collect($service->sectionOptions($this->enrollment(), $line->subject))->except([$line->effectiveSectionId()])->all()
                            : [])
                        ->helperText(fn (Get $get) => ($line = $this->line($get)) && count($service->sectionOptions($this->enrollment(), $line->subject)) < 2
                            ? 'No other section schedules this subject this semester.' : null)
                        ->required()->live(),
                    Text::make(fn (Get $get) => ($line = $this->line($get)) && $get('section_id')
                        && ($clash = $service->conflicts($this->enrollment(), $line->subject, (int) $get('section_id')))
                        ? 'Schedule conflict with '.implode(', ', $clash).'.' : '')
                        ->color('danger')->columnSpanFull(),
                    Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(255)->rows(2),
                    DatePicker::make('approved_on')->label('Date approved')->maxDate(today()),
                ]),
        ]);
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
