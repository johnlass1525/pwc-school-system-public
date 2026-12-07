<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Grades > Grade Sheets Final Report: a class's (subject of a section) final grades with every period, the status of
 * each period's grade sheet, and the printable final grade sheet signed by the instructor, dean / principal and
 * registrar.
 */
class GradeSheetsFinalReport extends GradesPage
{
    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Grade Sheets Final Report';

    protected static ?string $title = 'Grade Sheets Final Report';

    protected static ?string $slug = 'grades/final-report';

    protected static array $permissions = ['registrar.grades', 'registrar.verify_grades'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill(['term_id' => $term?->id, YearSemesterPicker::yearField('term_id') => $term?->schoolYear?->name]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            // The faculty portal's "Class selection" panel.
            SchemaSection::make('Class selection')->columns(2)->extraAttributes(['class' => 'faculty-selection'])->schema([
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()),
                    fn (Select $term) => $term->required()->live()->afterStateUpdated(fn (Set $set) => $set('section_id', null))),
                Select::make('section_id')->label('Section Handled')->searchable()->live()
                    ->options(fn (Get $get) => $get('term_id') ? Section::query()->with('gradeLevel')
                        ->whereIn('id', GradeSheet::query()->where('term_id', $get('term_id'))->select('section_id'))
                        ->unless(self::sheets()->seesAllClasses(auth()->user()), fn ($q) => $q
                            ->whereIn('id', self::sheets()->classesFor(auth()->user(), $get('term_id'))->select('section_id')))
                        ->get()
                        ->sortBy(fn (Section $s) => [$s->gradeLevel->sort_order, $s->name])
                        ->mapWithKeys(fn (Section $s) => [$s->id => $s->label])->all() : [])
                    ->afterStateUpdated(fn (Set $set) => $set('subject_id', null)),
                Select::make('subject_id')->label('Subject Handled')->placeholder('Select a subject')->searchable()->live()
                    ->options(fn (Get $get) => $get('term_id') && $get('section_id') ? Subject::query()
                        ->whereIn('id', GradeSheet::query()->where('term_id', $get('term_id'))->where('section_id', $get('section_id'))->select('subject_id'))
                        ->unless(self::sheets()->seesAllClasses(auth()->user()), fn ($q) => $q->whereIn('id', self::sheets()
                            ->classesFor(auth()->user(), $get('term_id'))->where('section_id', $get('section_id'))->select('subject_id')))
                        ->orderBy('code')->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])->all() : []),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.class-details')
                ->visible(fn () => $this->report() !== null)
                ->viewData(fn () => [
                    'schedules' => self::sheets()->classSchedules($this->data['term_id'], $this->data['section_id'], $this->data['subject_id']),
                    'section' => $this->report()['section'],
                    'subject' => $this->report()['subject'],
                ]),
            // The faculty portal's "Class roster", with every grading period and its sheet's status.
            SchemaSection::make('Class roster')
                ->visible(fn () => $this->report() !== null)
                ->description(fn () => $this->rosterDescription())
                ->schema(fn () => [
                    RepeatableEntry::make('finalGradeSheet')->hiddenLabel()->placeholder('No students in this class.')
                        ->state(fn () => $this->rosterRows())
                        ->table([
                            TableColumn::make('Student ID'), TableColumn::make('Student'),
                            ...collect($this->report()['periods'] ?? [])->map(fn (string $label) => TableColumn::make($label))->values()->all(),
                            TableColumn::make('Final grade'), TableColumn::make('Remarks'),
                        ])
                        ->schema([
                            TextEntry::make('number'), TextEntry::make('name'),
                            ...collect(array_keys($this->report()['periods'] ?? []))->map(fn (string $key) => TextEntry::make("period_{$key}")->placeholder('—'))->all(),
                            TextEntry::make('final')->placeholder('—'), TextEntry::make('remark')->placeholder('—'),
                        ]),
                ]),
        ]);
    }

    /** The class line, then each grading period's sheet status (Encoded, For verification, Verified...). */
    private function rosterDescription(): ?string
    {
        $report = $this->report();
        if ($report === null) {
            return null;
        }
        $statuses = collect($report['periods'])->map(fn (string $label, string $key) => $label.': '.($report['statuses'][$key]?->getLabel() ?? 'Not encoded'))->implode(' · ');

        return "{$report['subject']->code} {$report['subject']->name} · {$report['section']->label} · {$report['term']->name} — {$statuses}";
    }

    /** @return list<array<string, ?string>> */
    private function rosterRows(): array
    {
        $report = $this->report();
        if ($report === null) {
            return [];
        }
        $number = fn (?float $v) => $v === null ? null : GradingService::number($v);
        $decimals = $report['usesPoints'] ? 2 : 0;

        return collect($report['rows'])->map(fn (array $row) => [
            'number' => $row['student']->student_no,
            'name' => $row['student']->full_name,
            ...collect($row['grades'])->mapWithKeys(fn (?float $grade, string $key) => ["period_{$key}" => $number($grade)])->all(),
            'final' => $row['final'] === null ? null : number_format($row['final'], $decimals),
            'remark' => $row['remark'],
        ])->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print')
                ->icon(Heroicon::OutlinedPrinter)
                ->visible(fn () => $this->report() !== null)
                ->url(fn () => route('documents.final-grade-sheet', [$this->data['term_id'], $this->data['section_id'], $this->data['subject_id']]), shouldOpenInNewTab: true),
        ];
    }

    private static function sheets(): GradeSheetService
    {
        return app(GradeSheetService::class);
    }

    /** @return array<string, mixed>|null the chosen class's report, when the user may see it */
    private function report(): ?array
    {
        $term = ($id = $this->data['term_id'] ?? null) ? Term::find($id) : null;
        $section = ($id = $this->data['section_id'] ?? null) ? Section::find($id) : null;
        $subject = ($id = $this->data['subject_id'] ?? null) ? Subject::find($id) : null;
        if (! $term || ! $section || ! $subject) {
            return null;
        }
        if (! self::sheets()->seesAllClasses(auth()->user()) && ! self::sheets()->teaches(auth()->user(), $term->id, $section->id, $subject->id)) {
            return null;
        }

        return self::sheets()->finalReport($term, $section, $subject);
    }
}
