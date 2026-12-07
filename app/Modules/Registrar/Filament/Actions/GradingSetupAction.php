<?php

namespace App\Modules\Registrar\Filament\Actions;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradingSetup;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\GradingSetupService;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * School Years > Grading: the school year's grading setup per department (GradingSetupService): grading periods and
 * their weights, passing and lowest grade, and for College how grades are entered and the conversion table.
 */
class GradingSetupAction
{
    public static function make(): Action
    {
        return Action::make('grading')
            ->label('Grading')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->visible(fn () => (bool) auth()->user()?->can('registrar.setup'))
            ->modalHeading(fn (SchoolYear $record) => "Grading setup, {$record->name}")
            ->modalDescription('Grading periods, weights and passing grade per department for this school year. The final grade is the weighted average of the periods (equal weights = plain average). Once grades are encoded, the periods can no longer change; other changes recompute the final grades.')
            ->modalWidth('5xl')
            ->modalSubmitActionLabel('Save grading setup')
            ->fillForm(fn (SchoolYear $record) => self::fill($record))
            ->schema(fn (SchoolYear $record) => [
                Tabs::make('departments')->tabs(collect(Department::cases())->map(fn (Department $d) => self::tab($d, $record))->all()),
            ])
            ->action(function (array $data, SchoolYear $record, Action $action) {
                abort_unless(auth()->user()?->can('registrar.setup'), 403);
                $service = app(GradingSetupService::class);
                try {
                    $recomputed = DB::transaction(fn () => collect(Department::cases())
                        ->sum(fn (Department $d) => $service->save($record, $d, $data[$d->value] ?? [])));
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title('Grading setup not saved')->body($e->getMessage())->persistent()->send();
                    $action->halt();
                }
                Notification::make()->success()->title('Grading setup saved')
                    ->body($recomputed ? "{$recomputed} final grade(s) recomputed." : null)->send();
            });
    }

    /** @return array<string, array<string, mixed>> the form, from the school year's rules (or the ones it carries) */
    private static function fill(SchoolYear $year): array
    {
        $service = app(GradingSetupService::class);

        return collect(Department::cases())->mapWithKeys(function (Department $d) use ($service, $year) {
            $rules = $service->rules($d, $year->id);

            return [$d->value => [
                'periods' => collect($rules['periods'])->map(fn (string $label, string $key) => [
                    'key' => $key, 'label' => $label, 'weight' => self::number($rules['weights'][$key] ?? 1),
                ])->values()->all(),
                'entry' => $rules['entry'],
                'passing' => $d->usesPointScale() ? null : self::number($rules['passing']),
                'lowest' => self::number($rules['lowest']),
                'conversion' => collect($rules['conversion'])->map(fn (array $r) => [
                    'min' => self::number($r['min']), 'grade' => number_format($r['grade'], 2, '.', ''),
                ])->all(),
            ]];
        })->all();
    }

    private static function tab(Department $department, SchoolYear $year): Tab
    {
        $service = app(GradingSetupService::class);
        $locked = $service->hasGrades($year, $department);
        $college = $department->usesPointScale();
        $converts = fn (Get $get) => $get('entry') === GradingSetup::ENTRY_PERCENTAGE;
        $points = collect(config('grading.points_scale'))->mapWithKeys(fn ($g) => [number_format($g, 2, '.', '') => number_format($g, 2)])->all();

        return Tab::make($department->getLabel())->schema([
            Group::make()->statePath($department->value)->schema([
                Text::make(match (true) {
                    $locked => 'Grades are already encoded this school year: the periods and how grades are entered stay as they are.',
                    ! $service->hasOwnSetup($year, $department) => 'Not saved for this school year yet: showing the setup it uses now (the previous school year\'s, or the defaults).',
                    default => '',
                })->color('warning')->visible($locked || ! $service->hasOwnSetup($year, $department)),
                Repeater::make('periods')
                    ->label('Grading periods')
                    ->schema([
                        Hidden::make('key'),
                        TextInput::make('label')->label('Period')->required()->maxLength(40),
                        TextInput::make('weight')->label('Weight')->numeric()->minValue(0.01)->maxValue(100)->required()
                            ->helperText('Relative: 1, 1, 1 = equal; 30, 30, 40 = 30% / 30% / 40%.'),
                    ])
                    ->columns(2)
                    ->minItems(1)
                    ->maxItems(6)
                    ->reorderable(! $locked)
                    ->addable(! $locked)
                    ->deletable(! $locked)
                    ->addActionLabel('Add grading period'),
                Grid::make(3)->schema([
                    Select::make('entry')
                        ->label('Instructors enter')
                        ->options([
                            GradingSetup::ENTRY_PERCENTAGE => 'Percentage (converted to 1.00-5.00)',
                            GradingSetup::ENTRY_POINTS => 'Grade (1.00-5.00)',
                        ])
                        ->selectablePlaceholder(false)
                        ->disabled($locked)
                        ->dehydrated()
                        ->live()
                        ->visible($college),
                    TextInput::make('passing')->label('Passing grade')->numeric()->minValue(1)->maxValue(100)->suffix('%')
                        ->required(! $college)->visible(! $college),
                    TextInput::make('lowest')->label('Lowest grade that can be entered')->numeric()->minValue(0)->maxValue(99)->suffix('%')
                        ->helperText('DepEd floor: 60.')
                        ->visible(fn (Get $get) => ! $college || $converts($get)),
                ]),
                Repeater::make('conversion')
                    ->label('Percentage to grade')
                    ->helperText('The final percentage (rounded to a whole number) gets the grade of the first row it reaches; below the last row is 5.00.')
                    ->schema([
                        TextInput::make('min')->label('From %')->numeric()->minValue(0)->maxValue(100)->required(),
                        Select::make('grade')->label('Grade')->options($points)->required(),
                    ])
                    ->columns(2)
                    ->grid(['default' => 1, 'md' => 2])
                    ->reorderable(false)
                    ->addActionLabel('Add row')
                    ->visible(fn (Get $get) => $college && $converts($get)),
            ]),
        ]);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
