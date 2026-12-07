<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Models\GradeRelease;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Grades > Grade Releasing: release a term's grading period to the students of a department. Students then see the
 * period's grades whose sheets are verified (Grade Sheets Verification); a release can be withdrawn.
 */
class GradeReleasing extends GradesPage
{
    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Grade Releasing';

    protected static ?string $title = 'Grade Releasing';

    protected static ?string $slug = 'grades/releasing';

    protected static array $permissions = ['registrar.verify_grades'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['term_id' => Term::current()?->id, 'department' => Department::College->value]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->columns(2)->schema([
                Select::make('term_id')->label('School year / semester')->options(fn () => self::termOptions())->required()->live(),
                Select::make('department')->options(Department::class)->required()->live(),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.releasing')->viewData(fn () => ['periods' => $this->periods(), 'page' => $this]),
        ]);
    }

    private function term(): ?Term
    {
        return ($id = $this->data['term_id'] ?? null) ? Term::with('schoolYear')->find($id) : null;
    }

    private function department(): ?Department
    {
        $value = $this->data['department'] ?? null;

        return $value instanceof Department ? $value : Department::tryFrom((string) $value);
    }

    /** @return array<int, array<string, mixed>> the department's periods with their sheets and release */
    public function periods(): array
    {
        $term = $this->term();
        $department = $this->department();
        if (! $term || ! $department) {
            return [];
        }

        $sheets = GradeSheet::query()->where('term_id', $term->id)
            ->whereHas('section.gradeLevel', fn ($q) => $q->where('department', $department))->get()->groupBy('period');
        $releases = GradeRelease::query()->with('releaser')->where('term_id', $term->id)->where('department', $department)->get()->keyBy('period');

        return collect(app(GradingService::class)->periods($department, $term->school_year_id))
            ->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'sheets' => $sheets->get($key)?->count() ?? 0,
                'verified' => $sheets->get($key)?->where('status', GradeSheetStatus::Verified)->count() ?? 0,
                'release' => $releases->get($key),
            ])->values()->all();
    }

    public function releaseAction(): Action
    {
        return Action::make('release')
            ->label('Release')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Release '.($this->periodLabel($arguments['period'] ?? '')).' grades')
            ->modalDescription('Students of this department see the period grades of verified grade sheets. Sheets not yet verified show once they are verified.')
            ->action(function (array $arguments) {
                abort_unless(auth()->user()?->can('registrar.verify_grades'), 403);
                app(GradeSheetService::class)->release($this->term(), $this->department(), $arguments['period'], auth()->user());
                Notification::make()->success()->title('Grades released')->send();
            });
    }

    public function withdrawAction(): Action
    {
        return Action::make('withdraw')
            ->label('Withdraw release')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Students no longer see this period\'s grades until it is released again.')
            ->action(function (array $arguments) {
                abort_unless(auth()->user()?->can('registrar.verify_grades'), 403);
                app(GradeSheetService::class)->withdrawRelease($this->term(), $this->department(), $arguments['period']);
                Notification::make()->success()->title('Release withdrawn')->send();
            });
    }

    private function periodLabel(string $key): string
    {
        return collect($this->periods())->firstWhere('key', $key)['label'] ?? $key;
    }
}
