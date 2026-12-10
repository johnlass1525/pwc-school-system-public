<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Services\EntranceDataService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Registrar > Entrance Data (old system's ENTRANCE DATA PAGE): pick a student by ID or name to see their name, year and
 * course, then record the elementary, secondary and college schools attended, the admission date, the documents
 * presented (from the admission requirements for the student's course and school year of entry), remarks and the
 * Form 17 data (primary, intermediate and secondary schools and year ranges). Listed in the sidebar by RegistrarMenu.
 */
class EntranceDataPage extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Entrance Data';

    protected static ?string $slug = 'entrance-data';

    protected string $view = 'registrar::entrance-data';

    #[Url(as: 'student')]
    public ?int $studentId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed> */
    public ?array $entrance = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canSave(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => $this->studentId]);
        $this->loadEntrance();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Select::make('student_id')->label('Student ID')
                    ->placeholder('Search by student ID or name')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Student::query()
                        ->where(fn (Builder $q) => $q->where('student_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                        ->orderBy('last_name')->limit(20)->get()
                        ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                    ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                    ->afterStateUpdated(function ($state) {
                        $this->studentId = $state ? (int) $state : null;
                        $this->loadEntrance();
                    }),
            ]),
        ]);
    }

    public function entranceForm(Schema $schema): Schema
    {
        $service = app(EntranceDataService::class);
        $schools = fn () => $service->schoolNames();
        $school = fn (string $name, string $label) => TextInput::make($name)->label($label)->placeholder('N/A')->maxLength(255)->datalist($schools);
        $years = fn (string $level) => [
            TextInput::make("{$level}_from")->label('Year from')->numeric()->minValue(1900)->maxValue(now()->year + 1),
            TextInput::make("{$level}_to")->label('Year to')->numeric()->minValue(1900)->maxValue(now()->year + 1),
        ];

        return $schema->statePath('entrance')->disabled(! static::canSave())->components([
            Section::make('Educational Data')->schema([
                $school('elementary_school', 'Elementary'),
                $school('secondary_school', 'Secondary'),
                $school('college_school', 'College')->helperText('School last attended before this school (transferees).'),
            ]),
            Section::make('Entrance Data')->schema([
                DatePicker::make('admission_date')->label('Admission Date')->maxDate(now()),
                CheckboxList::make('documents_presented')->label('Documents Presented')->columns(2)
                    ->options(fn () => collect($this->requirements())->mapWithKeys(fn (string $name) => [$name => $name])->all())
                    ->visible(fn () => $this->requirements() !== []),
                TextEntry::make('no_requirements')->label('Documents Presented')
                    ->state('Please set the requirements for the course and school year of entry')->color('danger')->weight(FontWeight::Bold)
                    ->visible(fn () => $this->requirements() === []),
                Textarea::make('remarks')->label('Remarks')->rows(2)->maxLength(2000)
                    ->helperText('Only for the latest course graduated Entrance Data Remarks'),
            ]),
            Section::make('Form 17 Data')->schema([
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    $school('primary_school', 'Primary - School name')->columnSpan(['md' => 2]),
                    ...$years('primary'),
                ]),
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    $school('intermediate_school', 'Intermediate - School name')->columnSpan(['md' => 2]),
                    ...$years('intermediate'),
                ]),
                Grid::make(['default' => 1, 'md' => 4])->schema([
                    Text::make('Secondary - the Secondary school under Educational Data')->columnSpan(['md' => 2]),
                    ...$years('secondary'),
                ]),
            ]),
            Actions::make([
                Action::make('saveEntrance')->label('Save')->icon(Heroicon::OutlinedCheck)->action('save')->visible(static::canSave()),
            ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canSave(), 403);
        $student = $this->student();
        if (! $student) {
            return;
        }

        $data = $this->entranceForm->getState();
        app(EntranceDataService::class)->save($student, $data, auth()->user());
        Notification::make()->title('Entrance data saved')->success()->send();
    }

    public function student(): ?Student
    {
        return $this->studentId ? Student::query()->find($this->studentId) : null;
    }

    /** @return list<string> */
    public function requirements(): array
    {
        $student = $this->student();

        return $student ? app(EntranceDataService::class)->requirements($student) : [];
    }

    private function loadEntrance(): void
    {
        $student = $this->student();
        $entrance = $student ? app(EntranceDataService::class)->forStudent($student) : null;
        $this->entranceForm->fill($entrance ? [
            ...$entrance->only(['elementary_school', 'secondary_school', 'college_school', 'remarks',
                'primary_school', 'primary_from', 'primary_to', 'intermediate_school', 'intermediate_from', 'intermediate_to',
                'secondary_from', 'secondary_to']),
            'admission_date' => $entrance->admission_date?->toDateString(),
            'documents_presented' => $entrance->documents_presented ?? [],
        ] : []);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $student = $this->student();

        return [
            'student' => $student,
            'profile' => $student ? app(EntranceDataService::class)->profile($student) : null,
            'found' => $student?->entranceData()->exists() ?? false,
        ];
    }
}
