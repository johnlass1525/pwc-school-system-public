<?php

namespace App\Modules\Registrar\Filament\Pages\Admission;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Registrar > Admission Requirements > Admission Requirements: the documents a new student presents on admission (Form
 * 138, PSA birth certificate, good moral, ...), per department, course / strand and school year of entry; a blank one
 * applies to all. Entrance Data lists the matching ones as Documents Presented. Listed in the sidebar by RegistrarMenu.
 */
class AdmissionRequirements extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Admission Requirements';

    protected static ?string $slug = 'admission-requirements';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    /** Adding, editing and removing requirements needs registrar.setup. */
    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AdmissionRequirement::query()->with(['program', 'schoolYear']))
            ->heading('Documents presented on admission')
            ->description('A blank department, course / strand or school year means the requirement applies to all of them.')
            ->defaultSort(fn (Builder $query) => $query->orderBy('sort')->orderBy('name'))
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->emptyStateHeading('No admission requirements yet')
            ->columns([
                TextColumn::make('sort')->label('Order')->sortable(),
                TextColumn::make('name')->label('Requirement')->searchable()->sortable()->wrap(),
                TextColumn::make('department')->badge()->color('gray')->placeholder('All departments'),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('All courses')
                    ->description(fn (AdmissionRequirement $r) => $r->program?->name),
                TextColumn::make('schoolYear.name')->label('School year of entry')->placeholder('All school years'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('program_id')->label('Course / strand')->options(fn () => $this->programOptions(null))->searchable(),
                SelectFilter::make('school_year_id')->label('School year of entry')->options(fn () => $this->schoolYearOptions()),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add requirement')->model(AdmissionRequirement::class)
                    ->schema(fn () => $this->formFields())
                    ->visible(fn () => static::canChange()),
            ])
            ->recordActions([
                EditAction::make()->schema(fn () => $this->formFields())->visible(fn () => static::canChange()),
                DeleteAction::make()->label('Remove')
                    ->modalDescription('Removes the requirement from the list. Documents already recorded on students\' entrance data are kept.')
                    ->visible(fn () => static::canChange()),
            ]);
    }

    /** @return list<Component> */
    private function formFields(): array
    {
        return [
            TextInput::make('name')->label('Requirement')->required()->maxLength(255)
                ->placeholder('e.g. Form 138 (Report Card)'),
            Grid::make(2)->schema([
                Select::make('department')->options(Department::class)->placeholder('All departments')->live()
                    ->afterStateUpdated(fn (Set $set) => $set('program_id', null)),
                Select::make('program_id')->label('Course / strand')->placeholder('All courses')->searchable()
                    ->options(fn (Get $get) => $this->programOptions($get('department'))),
                Select::make('school_year_id')->label('School year of entry')->placeholder('All school years')
                    ->options(fn () => $this->schoolYearOptions()),
                TextInput::make('sort')->label('Order')->integer()->minValue(0)->maxValue(999)->default(0),
            ]),
            Toggle::make('is_active')->label('Active')->default(true),
        ];
    }

    /** @return array<int, string> */
    private function programOptions(mixed $department): array
    {
        $department = $department instanceof Department ? $department : Department::tryFrom((string) $department);

        return Program::query()->when($department, fn (Builder $q) => $q->where('department', $department->value))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"])->all();
    }

    /** @return array<int, string> */
    private function schoolYearOptions(): array
    {
        return SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all();
    }
}
