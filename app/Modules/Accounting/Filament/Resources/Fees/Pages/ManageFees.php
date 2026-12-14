<?php

namespace App\Modules\Accounting\Filament\Resources\Fees\Pages;

use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Filament\Resources\Fees\FeeResource;
use App\Modules\Accounting\Services\FeeMaintenanceService;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fees set up per course / strand: filters on top pick the school year, course, year level and semester.
 * One page for College fees and one for BED / SHS fees (FeeResource::COLLEGE, BASIC_EDUCATION).
 */
abstract class ManageFees extends ManageRecords
{
    protected static string $resource = FeeResource::class;

    /** FeeResource::COLLEGE or FeeResource::BASIC_EDUCATION. */
    abstract public function feeScope(): string;

    private function filter(string $name): ?string
    {
        return FeeResource::filterValue($this, $name);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New fee')->modalWidth('5xl'),
            Action::make('copyCourse')
                ->label('Copy fees from another course')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn () => auth()->user()->can('fees.setup'))
                ->fillForm(fn () => [
                    'school_year_id' => $this->filter('school_year_id') ?? FeeResource::currentSchoolYearId(),
                    'from_program_id' => FeeResource::DEFAULT_LIST,
                    'to_program_id' => ($v = $this->filter('program_id')) !== FeeResource::DEFAULT_LIST ? $v : null,
                    'categories' => [FeeCategory::tryFrom((string) $this->activeTab)?->value ?? FeeCategory::Miscellaneous->value],
                    'increase_percent' => 0,
                ])
                ->schema([
                    Select::make('school_year_id')->label('School year')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')),
                    Select::make('from_program_id')->label('Copy from')->required()->searchable()
                        ->options(fn () => FeeResource::courseOptions($this->feeScope())),
                    Select::make('to_program_id')->label('Copy to course / strand')->required()->searchable()
                        ->options(fn () => FeeResource::programOptions($this->feeScope())),
                    CheckboxList::make('categories')->label('Fees to copy')->required()
                        ->options(collect(FeeCategory::cases())->mapWithKeys(fn (FeeCategory $c) => [$c->value => $c->getLabel()]))
                        ->columns(3),
                    TextInput::make('increase_percent')->label('Change amounts by (%)')->numeric()->minValue(-100)->maxValue(100)
                        ->helperText('0 copies the same amounts; edit the copied fees afterwards. Fees the course already has are skipped.'),
                ])
                ->action(function (array $data) {
                    $copied = app(FeeMaintenanceService::class)->copyCourse(
                        SchoolYear::query()->findOrFail($data['school_year_id']),
                        $data['from_program_id'] === FeeResource::DEFAULT_LIST ? null : (int) $data['from_program_id'],
                        (int) $data['to_program_id'],
                        $data['categories'],
                        (float) ($data['increase_percent'] ?? 0),
                    );
                    $this->tableFilters['program_id']['value'] = (string) $data['to_program_id'];
                    $this->tableFilters['school_year_id']['value'] = (string) $data['school_year_id'];
                    Notification::make()->success()->title("{$copied} fees copied")
                        ->body('Now showing '.Program::query()->find($data['to_program_id'])?->code.'. Edit the amounts that differ.')->send();
                }),
            Action::make('tuitionList')
                ->label('Tuition list')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->visible(fn () => $this->feeScope() === FeeResource::COLLEGE)
                ->url(fn () => FeeResource::getUrl('tuition-list', ['school_year' => $this->filter('school_year_id') ?? FeeResource::currentSchoolYearId()])),
            Action::make('print')
                ->label('Print list')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('fees-documents.fee-list', array_filter([
                    'school_year' => $this->filter('school_year_id') ?? FeeResource::currentSchoolYearId(),
                    'course' => FeeResource::defaultProgramId($this) ?? FeeResource::DEFAULT_LIST,
                    'category' => $this->activeTab,
                    'scope' => $this->feeScope(),
                ])), shouldOpenInNewTab: true),
            ActionGroup::make([
                Action::make('copy')
                    ->label('Copy all fees to another school year')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn () => auth()->user()->can('fees.setup'))
                    ->schema([
                        Select::make('from_school_year_id')->label('Copy from')->required()
                            ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')),
                        Select::make('to_school_year_id')->label('Copy to')->required()
                            ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')),
                        TextInput::make('increase_percent')->label('Increase amounts by (%)')->numeric()->default(0)->minValue(-100)->maxValue(100)
                            ->helperText('0 copies the same amounts. Fees already in the target year are skipped.'),
                    ])
                    ->action(function (array $data) {
                        $copied = app(FeeMaintenanceService::class)->copy(
                            SchoolYear::query()->findOrFail($data['from_school_year_id']),
                            SchoolYear::query()->findOrFail($data['to_school_year_id']),
                            (float) ($data['increase_percent'] ?? 0),
                        );
                        Notification::make()->success()->title('Fees copied')
                            ->body("{$copied['fees']} fees, {$copied['excluded']} excluded subjects, {$copied['schemes']} payment schemes.")->send();
                    }),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray'),
        ];
    }

    public function getSubheading(): ?string
    {
        [$level, $strand] = FeeResource::splitYearLevel($this->filter('grade_level_id'));
        if ($strand) {
            return 'Fees of '.(FeeResource::yearLevelOptions()["{$level}-{$strand}"] ?? 'the chosen strand');
        }

        $course = $this->filter('program_id');
        if (! $course) {
            return 'Showing the fees of all '.FeeResource::scopeLabel($this->feeScope()).' courses; the Course column tells them apart. Choose a course / strand to set up its own fees.';
        }
        if ($course === FeeResource::DEFAULT_LIST) {
            return 'Showing the '.FeeResource::scopeLabel($this->feeScope()).' "All courses" default list. Choose a course / strand to set up its own fees.';
        }

        $program = Program::query()->find($course);

        return $program ? "Fees of {$program->code} - {$program->name}" : null;
    }

    public function getTabs(): array
    {
        return collect(FeeCategory::cases())
            ->mapWithKeys(fn (FeeCategory $c) => [$c->value => Tab::make($c->getLabel())->modifyQueryUsing(fn (Builder $query) => $query->where('category', $c))])
            ->all();
    }
}
