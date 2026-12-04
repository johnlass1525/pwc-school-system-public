<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Enrollment > Faculty pages for one faculty member and semester (the semester starts on the current one), with a
 * Print button. Each page names its view and the data it shows.
 */
abstract class FacultyTermPage extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Faculty';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The view under registrar::faculty. */
    abstract protected function facultyView(): string;

    /** @return array<string, mixed> the view's data */
    abstract protected function facultyData(Employee $employee, Term $term): array;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['employee_id' => request()->integer('employee') ?: null]);
    }

    protected function employee(): ?Employee
    {
        return ($id = $this->data['employee_id'] ?? null) ? Employee::query()->with(['department', 'position'])->find($id) : null;
    }

    protected function term(): ?Term
    {
        return ($id = $this->data['term_id'] ?? null) ? Term::query()->find($id) : null;
    }

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        $employee = $this->employee();
        $term = $this->term();

        return $employee && $term ? ['employee' => $employee, 'term' => $term, ...$this->facultyData($employee, $term)] : [];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()), fn (Select $term) => $term->live()),
                Select::make('employee_id')->label('Faculty')
                    ->options(fn () => ($term = $this->term()) ? app(FacultyLoadService::class)->faculty($term)
                        ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} - {$e->full_name}"])->all() : [])
                    ->searchable()->live(),
            ]),
            View::make('registrar::faculty.'.$this->facultyView())->viewData(fn () => $this->viewData()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    protected function printPayload(): array
    {
        abort_unless($this->employee() && $this->term(), 422, 'Choose the faculty member and semester first.');

        return [
            'subtitle' => "{$this->employee()->full_name} · {$this->term()->name}",
            'view' => 'registrar::faculty.'.$this->facultyView(),
            'data' => $this->viewData(),
            'landscape' => true,
        ];
    }
}
