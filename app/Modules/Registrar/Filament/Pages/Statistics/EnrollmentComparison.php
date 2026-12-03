<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;
use Filament\Forms\Components\Select;

/**
 * Statistics > Enrollment Comparison: enrollees per year level and course in two school years / semesters, with the
 * change and percent change (e.g. this school year against the last).
 */
class EnrollmentComparison extends StatisticsPage
{
    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Enrollment Comparison';

    protected static ?string $title = 'Enrollment comparison';

    protected static ?string $slug = 'statistics/enrollment-comparison';

    public function mount(): void
    {
        $current = SchoolYear::current();
        $previous = $current ? SchoolYear::query()->where('starts_on', '<', $current->starts_on)->orderByDesc('starts_on')->first() : null;
        $semester = Term::current()?->type->value;

        $this->form->fill([
            'compare_year_id' => $previous?->id, 'compare_semester' => $semester,
            'school_year_id' => $current?->id, 'semester' => $semester,
        ]);
    }

    protected function filterFields(): array
    {
        return [
            Select::make('compare_year_id')->label('Compare school year')
                ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->live(),
            Select::make('compare_semester')->label('Semester')->placeholder('Whole school year')
                ->options(self::semesterOptions())->live(),
            Select::make('school_year_id')->label('With school year')
                ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->live(),
            Select::make('semester')->label('Semester')->placeholder('Whole school year')
                ->options(self::semesterOptions())->live(),
        ];
    }

    protected function printPayload(): array
    {
        $data = $this->viewData();

        return [...parent::printPayload(), 'subtitle' => isset($data['firstLabel']) ? "{$data['firstLabel']} compared with {$data['secondLabel']}" : ''];
    }

    protected function statisticsView(): string
    {
        return 'enrollment-comparison';
    }

    protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array
    {
        $compareId = $this->data['compare_year_id'] ?? null;
        $compareSemester = TermType::tryFrom((string) ($this->data['compare_semester'] ?? ''));
        if (! $compareId) {
            return [];
        }

        $label = fn ($yearId, ?TermType $type) => SchoolYear::query()->whereKey($yearId)->value('name').($type ? ' '.$type->getLabel() : '');

        return [
            'comparison' => $service->comparison((int) $compareId, $compareSemester, $schoolYearId, $semester),
            'firstLabel' => $label($compareId, $compareSemester),
            'secondLabel' => $label($schoolYearId, $semester),
        ];
    }
}
