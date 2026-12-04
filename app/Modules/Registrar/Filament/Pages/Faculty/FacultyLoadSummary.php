<?php

namespace App\Modules\Registrar\Filament\Pages\Faculty;

use App\Modules\Accounts\Support\PageAccess;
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

/** Faculty > Summary of Faculty Load: every faculty member's classes and units against their maximum, for a semester. */
class FacultyLoadSummary extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Faculty';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Summary of Faculty Load';

    protected static ?string $title = 'Summary of faculty load';

    protected static ?string $slug = 'faculty/load-summary';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill([]);
    }

    private function term(): ?Term
    {
        return ($id = $this->data['term_id'] ?? null) ? Term::query()->find($id) : null;
    }

    /** @return array<string, mixed> */
    private function summaryData(): array
    {
        return ($term = $this->term()) ? ['rows' => app(FacultyLoadService::class)->summary($term)] : ['rows' => null];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema(
                YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()), fn (Select $term) => $term->live()),
            ),
            View::make('registrar::faculty.load-summary')->viewData(fn () => $this->summaryData()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    protected function printPayload(): array
    {
        return ['subtitle' => (string) $this->term()?->name, 'view' => 'registrar::faculty.load-summary', 'data' => $this->summaryData()];
    }
}
