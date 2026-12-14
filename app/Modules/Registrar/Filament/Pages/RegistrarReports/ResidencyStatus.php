<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Services\ResidencyStatusService;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Registrar > Residency Status, like the old system's RESIDENCY STATUS MONITORING: pick a student by ID or name to see
 * the messages set for them (documents submitted, registrar messages), name, course and curriculum year, units required,
 * year, status, total credit earned and GWA, the courses taken here, and every subject taken in this school (all
 * courses; passed, failed, INC, dropped), semester by semester, with units completed. Units and GWA can be hidden; Print gives the same as a PDF.
 * Listed in the sidebar by RegistrarMenu.
 */
class ResidencyStatus extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Residency Status Monitoring';

    protected static ?string $slug = 'residency-status';

    protected string $view = 'registrar::residency-status';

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
        $this->form->fill(['student_id' => $this->studentId, 'hide_units' => false, 'hide_gwa' => false]);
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
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    Checkbox::make('hide_units')->label('Hide Units Required and Units Completion Information')->live(),
                    Checkbox::make('hide_gwa')->label('Hide GWA Information')->live(),
                ]),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')->label('Refresh Page')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->action(fn () => null),
            Action::make('print')->label('Print Residence Status')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->visible(fn () => $this->studentId !== null)
                ->url(fn () => route('documents.residency-status', array_filter([
                    'student' => $this->studentId,
                    'hide_units' => ($this->data['hide_units'] ?? false) ? 1 : null,
                    'hide_gwa' => ($this->data['hide_gwa'] ?? false) ? 1 : null,
                ])), shouldOpenInNewTab: true),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $student = $this->studentId ? Student::query()->find($this->studentId) : null;
        $status = $student ? app(ResidencyStatusService::class)->build($student) : null;

        return [
            'status' => $status,
            'hideUnits' => (bool) ($this->data['hide_units'] ?? false),
            'hideGwa' => (bool) ($this->data['hide_gwa'] ?? false),
        ];
    }
}
