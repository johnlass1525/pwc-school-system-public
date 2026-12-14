<?php

namespace App\Modules\Accounting\Filament\Resources\Fees\Pages;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Services\TuitionListService;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Fee maintenance > Fees > Tuition list (old system's "List of tuition fee for <school year>"): every College course,
 * regular and evening, with its fee type and tuition for all years or per year level, as the printed list.
 * Edit sets a course's tuition (fees.setup); Print gives the same list as a PDF.
 */
class TuitionList extends Page
{
    protected static string $resource = FeeResource::class;

    protected string $view = 'accounting::tuition-list';

    protected static ?string $title = 'Tuition list';

    protected static ?string $breadcrumb = 'Tuition list';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill([
            'school_year_id' => request()->integer('school_year') ?: FeeResource::currentSchoolYearId(),
            'schedule' => in_array($s = request()->query('schedule'), ['regular', 'evening'], true) ? $s : 'all',
            'search' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('School year')->required()->live()->selectablePlaceholder(false)
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Radio::make('schedule')->label('Courses')->inline()->live()
                        ->options(['all' => 'All', ClassSchedule::Regular->value => 'Regular', ClassSchedule::Evening->value => 'Evening']),
                    TextInput::make('search')->label('Course')->placeholder('Search course code, name or major')->live(debounce: 400),
                ]),
            ]),
        ]);
    }

    public function schoolYear(): ?SchoolYear
    {
        return SchoolYear::query()->find($this->data['school_year_id'] ?? null);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function rows(): Collection
    {
        $year = $this->schoolYear();

        return $year ? app(TuitionListService::class)->rows($year, $this->schedule(), $this->data['search'] ?? null) : collect();
    }

    private function schedule(): ?string
    {
        return ($this->data['schedule'] ?? 'all') === 'all' ? null : $this->data['schedule'];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')
                ->label('Print list')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('fees-documents.tuition-list', array_filter([
                    'school_year' => $this->data['school_year_id'] ?? null,
                    'schedule' => $this->schedule(),
                ])), shouldOpenInNewTab: true),
            Action::make('collegeFees')
                ->label('College fees')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->url(fn () => FeeResource::getUrl('index')),
        ];
    }

    /** Row Edit: a course's fee type and tuition for all years or per year level. */
    public function editTuitionAction(): Action
    {
        $service = app(TuitionListService::class);
        $years = array_keys($service->levels());
        $ordinal = fn (int $y) => $y.match ($y) {
            1 => 'st', 2 => 'nd', 3 => 'rd', default => 'th'
        }.' Year';

        return Action::make('editTuition')
            ->label('Edit')
            ->visible(fn () => (bool) auth()->user()?->can('fees.setup'))
            ->modalHeading(fn (array $arguments) => 'Tuition of '.TuitionListService::label($this->program($arguments)))
            ->modalDescription(fn () => 'School year '.$this->schoolYear()?->name.'. Fill in ALL for one rate for every year, or a rate per year level. Leave everything blank to use the "All courses" College tuition.')
            ->fillForm(function (array $arguments) {
                $row = $this->rowFor($this->program($arguments));

                return [
                    'basis' => $row['basis']->value,
                    'all' => $row['default'] ? null : $row['all'],
                    ...collect($row['years'])->mapWithKeys(fn ($amount, $y) => ["y{$y}" => $amount])->all(),
                ];
            })
            ->schema([
                Select::make('basis')->label('Fee type')->required()->selectablePlaceholder(false)
                    ->options([FeeBasis::PerUnit->value => 'Per unit', FeeBasis::Fixed->value => 'Total tuition']),
                TextInput::make('all')->label('ALL')->numeric()->minValue(0),
                Grid::make(['default' => 2, 'md' => count($years) ?: 1])->schema(
                    array_map(fn (int $y) => TextInput::make("y{$y}")->label($ordinal($y))->numeric()->minValue(0), $years),
                ),
            ])
            ->action(function (array $data, array $arguments) use ($service, $years) {
                $program = $this->program($arguments);
                $service->save($this->schoolYear(), $program, FeeBasis::from($data['basis']), $data['all'] ?? null,
                    collect($years)->mapWithKeys(fn ($y) => [$y => $data["y{$y}"] ?? null])->all());
                Notification::make()->success()->title('Tuition saved')->body(TuitionListService::label($program))->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function program(array $arguments): Program
    {
        return Program::query()->where('department', Department::College)->findOrFail((int) ($arguments['program'] ?? 0));
    }

    /** @return array<string, mixed> */
    private function rowFor(Program $program): array
    {
        return app(TuitionListService::class)->rows($this->schoolYear())->firstWhere(fn ($row) => $row['program']->is($program));
    }
}
