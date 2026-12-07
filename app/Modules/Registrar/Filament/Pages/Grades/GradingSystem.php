<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Actions\GradingSetupAction;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\GradingSetupService;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Grades > Grading System: the school year's grading periods and weights, passing and lowest grade and the College
 * conversion table, per department; "Edit grading system" is the School Years > Grading setup.
 */
class GradingSystem extends GradesPage
{
    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Grading System';

    protected static ?string $title = 'Grading System';

    protected static ?string $slug = 'grades/grading-system';

    protected static array $permissions = ['registrar.view'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['school_year_id' => SchoolYear::current()?->id ?? SchoolYear::query()->orderByDesc('starts_on')->value('id')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Select::make('school_year_id')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->required()->live(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.grading-system')->viewData(fn () => ['departments' => $this->departments()]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            GradingSetupAction::make()
                ->label('Edit grading system')
                ->record(fn () => $this->schoolYear())
                ->visible(fn () => $this->schoolYear() !== null && (bool) auth()->user()?->can('registrar.setup')),
        ];
    }

    private function schoolYear(): ?SchoolYear
    {
        return ($id = $this->data['school_year_id'] ?? null) ? SchoolYear::find($id) : null;
    }

    /** @return array<int, array<string, mixed>> each department's setup for the school year */
    private function departments(): array
    {
        $year = $this->schoolYear();
        if (! $year) {
            return [];
        }
        $service = app(GradingSetupService::class);

        return collect(Department::cases())->map(fn (Department $d) => [
            'label' => $d->getLabel(),
            'points' => $d->usesPointScale(),
            'own' => $service->hasOwnSetup($year, $d),
            'rules' => $service->rules($d, $year->id),
            'entersPercentage' => $d->usesPointScale() && $service->rules($d, $year->id)['entry'] === GradingSetup::ENTRY_PERCENTAGE,
        ])->all();
    }
}
