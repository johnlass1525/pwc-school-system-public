<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Services\ResidencyEvaluationService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Registrar > Student Course Evaluation (old system's STUDENT RESIDENCY EVALUATION): pick a student by ID or name to
 * see their course, year level, status, units required and taken, GWA, and the curriculum residency evaluation (each
 * year and semester's subjects with units, credit earned and remark; passing and partial-credit subjects highlighted;
 * required and credited units per term). Print gives the checklist PDF. Listed in the sidebar by RegistrarMenu.
 */
class StudentCourseEvaluation extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Student Residency Evaluation';

    protected static ?string $slug = 'student-course-evaluation';

    protected string $view = 'registrar::student-course-evaluation';

    #[Url(as: 'student')]
    public ?int $studentId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['student_id' => $this->studentId]);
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
                    ->afterStateUpdated(fn ($state) => $this->studentId = $state ? (int) $state : null),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->visible(fn () => $this->student()?->curriculum_id !== null)
                ->url(fn () => route('documents.checklist', $this->studentId), shouldOpenInNewTab: true),
        ];
    }

    public function student(): ?Student
    {
        return $this->studentId ? Student::query()->find($this->studentId) : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $student = $this->student();

        return ['evaluation' => $student ? app(ResidencyEvaluationService::class)->evaluate($student) : null];
    }
}
