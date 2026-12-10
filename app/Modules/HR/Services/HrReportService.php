<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeEducationRecord;
use App\Modules\HR\Models\EmployeeOfficialBusiness;
use App\Modules\HR\Models\EmployeePersonnelRecord;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class HrReportService
{
    public function paginate(HrReport $report, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        if ($query = $this->listing($report, $filters)) {
            return $query->paginate($perPage, page: $page)
                ->through(fn (Model $record): array => $this->listingRow($report, $record));
        }

        $firstRow = ($page - 1) * $perPage;
        $total = 0;
        $currentPage = [];
        foreach ($this->computedRows($report, $filters) as $row) {
            if ($total >= $firstRow && count($currentPage) < $perPage) {
                $currentPage[] = $row;
            }
            $total++;
        }

        return new LengthAwarePaginator($currentPage, $total, $perPage, $page);
    }

    /** @return iterable<array<string, int|string|null>> */
    public function rows(HrReport $report, array $filters): iterable
    {
        if ($query = $this->listing($report, $filters)) {
            return $query->lazy(200)->map(fn (Model $record): array => $this->listingRow($report, $record));
        }

        return $this->computedRows($report, $filters);
    }

    private function listing(HrReport $report, array $filters): ?Builder
    {
        return match ($report) {
            HrReport::Separating, HrReport::Separated => $this->dateRange(
                $this->employeeRecords($filters, includeArchived: true)->with(['position' => fn ($query) => $query->withTrashed()])
                    ->whereNotIn('employment_status', EmploymentStatus::active())
                    ->whereDate('date_separated', $report === HrReport::Separating ? '>=' : '<', today())
                    ->orderBy('date_separated', $report === HrReport::Separating ? 'asc' : 'desc')->orderBy('id'),
                $filters, 'date_separated',
            ),
            HrReport::Education => $this->history(EmployeeEducationRecord::query(), $filters)
                ->orderByDesc('year_graduated')->orderBy('employee_id')->orderBy('id'),
            HrReport::Trainings => $this->personnelHistory(PersonnelScreen::Trainings, $filters),
            HrReport::Offenses => $this->personnelHistory(PersonnelScreen::Offenses, $filters),
            HrReport::EmployeeRelations => $this->personnelHistory(PersonnelScreen::Relations, $filters),
            HrReport::GroupAffiliations => $this->personnelHistory(PersonnelScreen::Affiliations, $filters),
            HrReport::GovernmentIds => $this->employeeRecords($filters)->active()
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id'),
            HrReport::Supervisory => $this->employeeRecords($filters)->active()
                ->with(['position' => fn ($query) => $query->withTrashed(), 'supervisor'])
                ->when($filters['supervisor_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('supervisor_id', $id))
                ->orderBy('last_name')->orderBy('first_name')->orderBy('id'),
            HrReport::LeaveApplications => $this->dateRange(
                $this->history(LeaveRequest::query()->with('leaveType'), $filters)
                    ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                    ->when($filters['leave_type_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('leave_type_id', $id))
                    ->orderByDesc('starts_on')->orderByDesc('id'),
                $filters, 'starts_on', 'ends_on',
            ),
            HrReport::OfficialBusiness => $this->dateRange(
                $this->history(EmployeeOfficialBusiness::query(), $filters)->orderByDesc('starts_on')->orderByDesc('id'),
                $filters, 'starts_on', 'ends_on',
            ),
            default => null,
        };
    }

    private function history(Builder $query, array $filters): Builder
    {
        return $query->with(['employee' => fn ($query) => $query->withTrashed(), 'employee.department' => fn ($query) => $query->withTrashed()])
            ->whereHas('employee', fn (Builder $query) => $this->filterEmployees($query->withTrashed(), $filters));
    }

    private function personnelHistory(PersonnelScreen $kind, array $filters): Builder
    {
        return $this->dateRange(
            $this->history(EmployeePersonnelRecord::query()->where('kind', $kind), $filters)
                ->orderByDesc('recorded_on')->orderBy('employee_id')->orderBy('id'),
            $filters, 'recorded_on',
        );
    }

    private function employeeRecords(array $filters, bool $includeArchived = false): Builder
    {
        $employees = Employee::withTrashed($includeArchived)->with(['department' => fn ($query) => $query->withTrashed()]);

        return $this->filterEmployees($employees, $filters);
    }

    private function filterEmployees(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['department_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('department_id', $id))
            ->when($filters['employee_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id));
    }

    private function dateRange(Builder $query, array $filters, string $startsOn, ?string $endsOn = null): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate($endsOn ?? $startsOn, '>=', $date))
            ->when($filters['through'] ?? null, fn (Builder $query, string $date) => $query->whereDate($startsOn, '<=', $date));
    }

    /** @return array<string, int|string|null> */
    private function listingRow(HrReport $report, Model $record): array
    {
        $employee = $record instanceof Employee ? $record : $record->employee;
        $header = $this->employeeRow($employee);

        if ($record instanceof EmployeePersonnelRecord) {
            return $header + $this->personnelRow($report, $record);
        }

        return $header + match ($report) {
            HrReport::GovernmentIds => [
                'sss' => $record->sss_no, 'tin' => $record->tin, 'pagibig' => $record->pagibig_no, 'peraa' => $record->peraa_no,
            ],
            HrReport::Separating, HrReport::Separated => [
                'position' => $record->position?->title, 'hired_on' => $record->date_hired?->format('M j, Y'),
                'separated_on' => $record->date_separated?->format('M j, Y'), 'status' => $record->employment_status->getLabel(),
            ],
            HrReport::Education => [
                'level' => $record->education_level, 'school' => $record->school_name,
                'degree' => $record->degree_program, 'major' => $record->major, 'graduated' => $record->year_graduated,
            ],
            HrReport::LeaveApplications => [
                'type' => $record->leaveType?->name,
                'dates' => $record->starts_on->format('M j, Y').' – '.$record->ends_on->format('M j, Y'),
                'days' => $this->days((float) $record->days), 'filed_on' => $record->created_at?->format('M j, Y'),
                'status' => $record->status->getLabel(),
            ],
            HrReport::OfficialBusiness => [
                'dates' => collect([$record->dateLabel(), $record->timeLabel()])->filter()->implode(' · '),
                'duration' => $record->durationLabel(), 'purpose' => $record->purpose, 'destination' => $record->destination,
                'comments' => $record->comments, 'logout_verified' => $record->logout_verified ? 'Yes' : 'No',
            ],
            HrReport::Supervisory => [
                'team' => $record->team, 'position' => $record->position?->title,
                'supervisor' => $record->supervisor?->full_name ?? 'Unassigned', 'supervisor_no' => $record->supervisor?->employee_no,
            ],
        };
    }

    /** @return array<string, int|string|null> */
    private function personnelRow(HrReport $report, EmployeePersonnelRecord $record): array
    {
        $details = $record->details ?? [];
        $row = ['title' => $record->title, 'recorded_on' => $record->recorded_on?->format('M j, Y')];
        if (filled($details['ended_on'] ?? null)) {
            $row['ended_on'] = Carbon::parse($details['ended_on'])->format('M j, Y');
        }

        return $row + match ($report) {
            HrReport::Children => ['school' => $details['occupation_or_school'] ?? null],
            HrReport::Trainings => [
                'organizer' => $details['organizer'] ?? null, 'venue' => $details['venue'] ?? null,
                'hours' => isset($details['hours']) ? (string) $details['hours'] : null,
            ],
            HrReport::Research => ['sponsor' => $details['sponsor'] ?? null, 'role' => $details['role'] ?? null],
            HrReport::Offenses => ['status' => $details['status'] ?? null, 'action' => $details['action'] ?? null],
            HrReport::EmployeeRelations => ['type' => $details['category'] ?? null, 'status' => $details['status'] ?? null],
            HrReport::GroupAffiliations => ['role' => $details['role'] ?? null],
        };
    }

    /** @return array{employee_no: string, employee: string, department: ?string} */
    private function employeeRow(Employee $employee): array
    {
        return ['employee_no' => $employee->employee_no, 'employee' => $employee->full_name, 'department' => $employee->department?->name];
    }

    /** @return iterable<array<string, int|string|null>> */
    private function computedRows(HrReport $report, array $filters): iterable
    {
        return match ($report) {
            HrReport::Children => $this->classifiedPersonnelRows($report, $filters, PersonnelScreen::Family, 'relationship', 'Child'),
            HrReport::Research => $this->classifiedPersonnelRows($report, $filters, PersonnelScreen::Scholarships, 'category', 'Research'),
            HrReport::Skills => $this->competencies($filters),
            HrReport::LeaveSummary => $this->leaveSummary($filters),
            HrReport::Demographics => $this->demographics($this->employeeRecords($filters)->active()->get()),
            HrReport::Manpower => $this->manpower($this->employeeRecords($filters)->active()->get()),
        };
    }

    /** @return LazyCollection<int, array<string, int|string|null>> */
    private function classifiedPersonnelRows(HrReport $report, array $filters, PersonnelScreen $kind, string $field, string $value): LazyCollection
    {
        return $this->personnelHistory($kind, $filters)->lazy(200)
            ->filter(fn (EmployeePersonnelRecord $record): bool => ($record->details[$field] ?? null) === $value)
            ->map(fn (EmployeePersonnelRecord $record): array => $this->listingRow($report, $record));
    }

    /** @return iterable<array<string, int|string|null>> */
    private function competencies(array $filters): iterable
    {
        $employees = $this->employeeRecords($filters, includeArchived: true)->whereNotNull('personnel_details')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        foreach ($employees->lazy(200) as $employee) {
            $details = $employee->personnel_details;
            $header = $this->employeeRow($employee);
            foreach (($details['skills'] ?? []) as $skill) {
                yield $header + [
                    'type' => 'Skill', 'name' => $skill['name'], 'level' => $skill['level'] ?? null,
                    'years' => isset($skill['years']) ? (string) $skill['years'] : null,
                ];
            }
            foreach (($details['languages'] ?? []) as $language) {
                $abilities = array_filter(['speak', 'read', 'write'], fn (string $ability): bool => (bool) ($language[$ability] ?? false));
                yield $header + [
                    'type' => 'Language', 'name' => $language['name'], 'level' => $language['fluency'] ?? null,
                    'abilities' => $abilities === [] ? null : implode(', ', array_map(ucfirst(...), $abilities)),
                ];
            }
        }
    }

    /** @return LazyCollection<int, array<string, int|string|null>> */
    private function leaveSummary(array $filters): LazyCollection
    {
        $year = (int) ($filters['year'] ?? LeaveInterval::currentYear());
        $types = LeaveType::query()
            ->when($filters['leave_type_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id))
            ->orderBy('name')->get()->keyBy('id');
        $employees = $this->employeeRecords($filters)
            ->whereIn('employment_status', EmploymentStatus::eligibleForLeave())
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');

        return LazyCollection::make(function () use ($employees, $types, $year): iterable {
            foreach ($employees->lazy(100)->chunk(100) as $chunk) {
                $balances = app(LeaveService::class)->balancesForEmployees($chunk->collect(), $types, $year);
                foreach ($chunk as $employee) {
                    foreach ($balances[$employee->id] ?? [] as $typeId => $balance) {
                        yield $this->employeeRow($employee) + [
                            'type' => $types[$typeId]->name,
                            'credits' => $this->days($balance['credits']),
                            'used' => $this->days($balance['used']),
                            'pending' => $this->days($balance['pending']),
                            'available' => $this->days($balance['available']),
                        ];
                    }
                }
            }
        });
    }

    private function days(?float $days): string
    {
        return $days === null ? 'Unlimited' : rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }

    private function demographics(Collection $employees): Collection
    {
        $dimensions = [
            'Sex' => fn (Employee $employee): string => $employee->sex?->getLabel() ?? 'Unspecified',
            'Age group' => fn (Employee $employee): string => match (true) {
                $employee->age === null => 'Unspecified',
                $employee->age < 25 => 'Under 25',
                $employee->age < 35 => '25–34',
                $employee->age < 45 => '35–44',
                $employee->age < 55 => '45–54',
                $employee->age < 65 => '55–64',
                default => '65 and over',
            },
            'Civil status' => fn (Employee $employee): string => $employee->civil_status?->getLabel() ?? 'Unspecified',
        ];

        return collect($dimensions)->flatMap(fn (callable $groupBy, string $category): Collection => $employees->countBy($groupBy)
            ->sortKeys()->map(fn (int $count, string $group): array => [
                'category' => $category, 'group' => $group, 'count' => $count,
                'share' => number_format(100 * $count / $employees->count(), 1).'%',
            ])->values());
    }

    private function manpower(Collection $employees): Collection
    {
        $groups = $employees->groupBy(fn (Employee $employee): int => $employee->department_id ?? 0)
            ->map(fn (Collection $group): array => [
                'department' => $group->first()->department?->name ?? 'Unassigned',
                ...$this->headcount($group),
            ])->sortBy('department')->values();

        return $groups->push(['department' => 'Total', ...$this->headcount($employees)]);
    }

    /** @return array<string, int> */
    private function headcount(Collection $employees): array
    {
        $counts = $employees->countBy(fn (Employee $employee): string => $employee->employment_status->value);
        $totals = [];

        foreach (EmploymentStatus::active() as $status) {
            $totals[$status->value] = $counts[$status->value] ?? 0;
        }

        return $totals + ['total' => $employees->count()];
    }
}
