<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Change of Subjects > Re-assign units enrolled (Lec/Lab enrollment): take a subject's lecture only, laboratory only,
 * or both. The units counted for the load and tuition follow (re-assess the student after).
 */
class ReassignUnits extends ChangeOfSubjectsPage
{
    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Re-assign units (Lec/Lab)';

    protected static ?string $title = 'Change of subjects: re-assign units enrolled (Lec/Lab)';

    protected static ?string $slug = 'reassign-units';

    protected function blankFields(): array
    {
        return ['line_id' => null, 'part' => 'both', 'reason' => null, 'approved_on' => today()->toDateString()];
    }

    private function line(Get $get): ?EnrollmentSubject
    {
        $e = $this->enrollment();

        return $e && $get('line_id') ? $e->subjects()->with('subject')->find($get('line_id')) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),
            ...$this->studentAndLoad(),
            Section::make('Re-assign units enrolled')->columnSpanFull()->columns(['default' => 1, 'md' => 2])
                ->visible(fn () => $this->enrollment() !== null)
                ->schema([
                    Select::make('line_id')->label('Subject')
                        ->options(fn () => collect($this->loadData()['rows'])->mapWithKeys(fn ($r) => [$r['id'] => "{$r['code']} - {$r['title']} ({$r['part']}, ".number_format($r['units'], 1).' units)'])->all())
                        ->required()->live()
                        ->afterStateUpdated(fn (Set $set, Get $get) => $set('part', $this->line($get)?->part ?? 'both')),
                    ToggleButtons::make('part')->label('Enrolled in')
                        ->options(fn (Get $get) => ($s = $this->line($get)?->subject) ? [
                            'both' => sprintf('Lecture + Lab (%.1f)', $s->units),
                            'lec' => sprintf('Lecture only (%.1f)', $s->lec_units),
                            'lab' => sprintf('Lab only (%.1f)', $s->lab_units),
                        ] : ['both' => 'Lecture + Lab', 'lec' => 'Lecture only', 'lab' => 'Lab only'])
                        ->disableOptionWhen(fn (string $value, Get $get) => ($s = $this->line($get)?->subject)
                            && (($value === 'lec' && (float) $s->lec_units <= 0) || ($value === 'lab' && (float) $s->lab_units <= 0)))
                        ->inline()->required(),
                    Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(255)->rows(2)
                        ->placeholder('e.g. lecture credited from previous school'),
                    DatePicker::make('approved_on')->label('Date approved')->maxDate(today()),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('reassign')
                ->footer([Actions::make([
                    Action::make('reassign')->label('Save')->icon(Heroicon::OutlinedCheckCircle)->submit('reassign')
                        ->visible(fn () => $this->enrollment() !== null),
                ])]),
        ]);
    }

    public function reassign(ChangeOfSubjectsService $service): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $line = $this->enrollment()?->subjects()->with(['subject', 'enrollment'])->findOrFail($data['line_id']);

        try {
            $line = $service->setPart($line, $data['part'] === 'both' ? null : $data['part'], $data['reason'], $data['approved_on'] ?? null);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        Notification::make()->success()->title("{$line->subject->code}: {$line->partLabel()}, ".number_format($line->unitsEnrolled(), 1).' units')
            ->body('Re-assess the student on Assessment so tuition follows.')->send();
        $this->afterPick();
    }
}
