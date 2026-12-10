<?php

namespace App\Modules\Registrar\Filament\Pages\Admission;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\AdmissionRequirement;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Registrar > Admission Requirements > Copy Requirements: copy the admission requirements set for one school year of
 * entry (or those for every school year) to another school year, optionally only one department's or course's. A
 * requirement already set for the target school year (same name, department and course) is skipped. Needs
 * registrar.setup.
 */
class CopyRequirements extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Copy Requirements';

    protected static ?string $slug = 'admission/copy-requirements';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public static function canCopy(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }

    public function mount(): void
    {
        $this->form->fill(['to_school_year_id' => SchoolYear::current()?->id]);
    }

    public function form(Schema $schema): Schema
    {
        $years = fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all();

        return $schema->statePath('data')->components([
            Section::make('Copy admission requirements')->schema([
                Grid::make(2)->schema([
                    Select::make('from_school_year_id')->label('From school year of entry')->placeholder('Requirements for every school year')
                        ->options($years)->live(),
                    Select::make('to_school_year_id')->label('To school year of entry')->required()->options($years)->live()
                        ->different('from_school_year_id'),
                    Select::make('department')->options(Department::class)->placeholder('All departments')->live(),
                    Select::make('program_id')->label('Course / strand')->placeholder('All courses')->searchable()->live()
                        ->options(fn (Get $get) => Program::query()->when($get('department'), fn (Builder $q, $d) => $q->where('department', $d))
                            ->orderBy('code')->pluck('code', 'id')->all()),
                ]),
                Text::make(fn (Get $get) => $this->sourceQuery($get('from_school_year_id'), $get('department'), $get('program_id'))->count().' requirement(s) to copy.'),
                Actions::make([
                    Action::make('copy')->label('Copy requirements')->icon(Heroicon::OutlinedDocumentDuplicate)
                        ->visible(fn () => static::canCopy())
                        ->requiresConfirmation()
                        ->action('copy'),
                ]),
            ]),
        ]);
    }

    public function copy(): void
    {
        abort_unless(static::canCopy(), 403);
        $data = $this->form->getState();
        $copied = 0;
        $skipped = 0;
        DB::transaction(function () use ($data, &$copied, &$skipped) {
            foreach ($this->sourceQuery($data['from_school_year_id'] ?? null, $data['department'] ?? null, $data['program_id'] ?? null)->get() as $requirement) {
                $exists = AdmissionRequirement::query()->where('school_year_id', $data['to_school_year_id'])
                    ->where('name', $requirement->name)
                    ->where('department', $requirement->department?->value)
                    ->where('program_id', $requirement->program_id)->exists();
                if ($exists) {
                    $skipped++;

                    continue;
                }
                $requirement->replicate()->fill(['school_year_id' => $data['to_school_year_id']])->save();
                $copied++;
            }
        });

        Notification::make()->success()->title("{$copied} requirement(s) copied")->body($skipped ? "{$skipped} already set for that school year." : null)->send();
    }

    private function sourceQuery(mixed $fromSchoolYearId, mixed $department, mixed $programId): Builder
    {
        $department = $department instanceof Department ? $department->value : $department;

        return AdmissionRequirement::query()->where('is_active', true)
            ->when(filled($fromSchoolYearId), fn (Builder $q) => $q->where('school_year_id', $fromSchoolYearId), fn (Builder $q) => $q->whereNull('school_year_id'))
            ->when(filled($department), fn (Builder $q) => $q->where('department', $department))
            ->when(filled($programId), fn (Builder $q) => $q->where('program_id', $programId));
    }
}
