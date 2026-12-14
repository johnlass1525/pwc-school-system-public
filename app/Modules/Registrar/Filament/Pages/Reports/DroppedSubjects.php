<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Enrollment > Reports > Dropped Subject Student List, like the old system's LISTS OF STUDENTS WHO DROPPED SUBJECTS page:
 * Only show students with all subjects dropped, a date range (empty = the whole offering school year), the offering
 * school year and term, and Show By (specific ID or name, college, course, major, year level). Proceed lists the
 * students grouped by college: student ID, student name, course / major, and the subjects dropped. Print gives a PDF.
 */
class DroppedSubjects extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Dropped Subject Student List';

    protected static ?string $title = 'Lists of students who dropped subjects';

    protected static ?string $slug = 'reports/dropped-subjects';

    protected string $view = 'registrar::dropped-subjects';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed>|null the criteria of the last Proceed */
    public ?array $criteria = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'all_dropped' => false,
            'from' => null,
            'to' => null,
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value ?? TermType::FirstSemester->value,
            'search' => null,
            'department' => null,
            'program_id' => null,
            'major' => null,
            'grade_level_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Checkbox::make('all_dropped')->label('Only show students with all subjects dropped'),
                Fieldset::make('Date Range')->schema([
                    DatePicker::make('from')->label('From')->maxDate(fn (Get $get) => $get('to'))
                        ->helperText('Leave the date range empty to view the complete offering school year.'),
                    DatePicker::make('to')->label('To')->minDate(fn (Get $get) => $get('from')),
                ])->columns(['default' => 1, 'md' => 2]),
                Fieldset::make('Offering School Year')->schema([
                    Select::make('school_year_id')->label('School year')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('term_type')->label('Term')->required()->selectablePlaceholder(false)
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                ])->columns(['default' => 1, 'md' => 2]),
                Fieldset::make('Show By')->schema([
                    TextInput::make('search')->label('Specific ID')->placeholder('Student ID or name'),
                    Select::make('department')->label('College/School')->placeholder('All')->live()
                        ->afterStateUpdated(fn (Set $set) => [$set('program_id', null), $set('major', null), $set('grade_level_id', null)])
                        ->options(collect(Department::cases())->mapWithKeys(fn (Department $d) => [$d->value => $d->getLabel()])->all()),
                    Select::make('program_id')->label('Course')->placeholder('All')->searchable()->live()
                        ->afterStateUpdated(fn (Set $set) => $set('major', null))
                        ->options(fn (Get $get) => Program::query()->when($get('department'), fn ($q, $d) => $q->where('department', $d))
                            ->orderBy('code')->pluck('code', 'id')->all()),
                    Select::make('major')->label('Major')->placeholder('All')
                        ->options(fn (Get $get) => $this->majors($get('program_id'))),
                    Select::make('grade_level_id')->label('Year Level')->placeholder('All')
                        ->options(fn (Get $get) => GradeLevel::query()->when($get('department'), fn ($q, $d) => $q->where('department', $d))
                            ->orderBy('sort_order')->pluck('name', 'id')->all()),
                ])->columns(['default' => 1, 'md' => 2]),
                Grid::make(1)->schema([
                    Actions::make([Action::make('proceed')->label('Proceed')->action(fn () => $this->proceed())]),
                ]),
            ]),
        ]);
    }

    /** @return array<string, string> the majors of the course's curricula (and the course's own) */
    private function majors(mixed $programId): array
    {
        if (blank($programId)) {
            return [];
        }

        return Curriculum::query()->where('program_id', $programId)->whereNotNull('major')->pluck('major')
            ->push(Program::query()->whereKey($programId)->value('major'))
            ->map(fn ($major) => mb_strtoupper(trim((string) $major)))->filter()->unique()->sort()
            ->mapWithKeys(fn (string $major) => [$major => $major])->all();
    }

    public function proceed(): void
    {
        $this->criteria = $this->form->getState();
    }

    /** @return list<array<string, string>>|null the students of the last Proceed */
    public function rows(): ?array
    {
        return $this->criteria === null ? null : app(EnrollmentReportService::class)->droppedStudents($this->criteria);
    }

    protected function getHeaderActions(): array
    {
        return collect($this->printHeaderActions())->each(fn ($action) => $action->visible(fn () => $this->criteria !== null))->all();
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        $c = $this->criteria ?? [];
        $range = collect([$c['from'] ?? null, $c['to'] ?? null])->filter()->map(fn ($d) => Carbon::parse($d)->format('M j, Y'));

        return [
            'subtitle' => collect([
                SchoolYear::query()->whereKey($c['school_year_id'] ?? 0)->value('name'),
                TermType::tryFrom((string) ($c['term_type'] ?? ''))?->getLabel(),
                $range->isNotEmpty() ? 'Dropped '.(($c['from'] ?? null) ? 'from '.Carbon::parse($c['from'])->format('M j, Y') : '').(($c['to'] ?? null) ? ' to '.Carbon::parse($c['to'])->format('M j, Y') : '') : null,
                ($c['all_dropped'] ?? false) ? 'Only students with all subjects dropped' : null,
            ])->filter()->implode(' · '),
            'columns' => ['Student ID', 'Student Name', 'Course / Major', 'Subjects Dropped'],
            'rows' => collect($this->rows() ?? [])->map(fn (array $r) => ['group' => 'COLLEGE : '.$r['college'], 'cells' => [
                $r['student_no'], $r['name'], $r['course'], $r['subjects'],
            ]])->all(),
        ];
    }
}
