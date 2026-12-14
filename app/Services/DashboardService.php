<?php

namespace App\Services;

use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Numbers for the dashboard widgets (read-only). */
class DashboardService
{
    public function schoolYear(): ?SchoolYear
    {
        return SchoolYear::current();
    }

    /**
     * The term the school is in now: the current school year's term whose dates include today,
     * else the one open for enrollment, else its latest term that has enrollments.
     */
    public function currentTerm(): ?Term
    {
        $year = $this->schoolYear();
        if (! $year) {
            return null;
        }

        $terms = Term::query()->where('school_year_id', $year->id)->get();
        $today = today();

        return $terms->first(fn (Term $t) => $t->starts_on && $t->ends_on && $today->between($t->starts_on, $t->ends_on) && $t->type->value !== 'full_year')
            ?? $terms->first(fn (Term $t) => $t->enrollment_open && $t->type->value !== 'full_year')
            ?? $terms->sortByDesc(fn (Term $t) => $t->enrollments()->count())->first();
    }

    /** Enrolled (not withdrawn) enrollments in the current school year: full-year (basic ed) + the current semester. */
    private function enrolledQuery()
    {
        $year = $this->schoolYear();
        $term = $this->currentTerm();

        return Enrollment::query()
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->whereHas('term', fn ($query) => $query->where('school_year_id', $year?->id ?? 0)
                ->where(fn ($query) => $query->where('type', 'full_year')->when($term, fn ($query) => $query->orWhere('terms.id', $term->id))));
    }

    /** @return array{active_students: int, enrolled: int, new_this_month: int, sections: int, irregular: int, schedules: int, documents_this_month: int} */
    public function registrarCounts(): array
    {
        $year = $this->schoolYear();
        $term = $this->currentTerm();

        return [
            'active_students' => Student::query()->active()->count(),
            'enrolled' => (clone $this->enrolledQuery())->count(),
            'new_this_month' => Student::query()->where('created_at', '>=', now()->startOfMonth())->count(),
            'sections' => $year ? Section::query()->where('school_year_id', $year->id)->count() : 0,
            'irregular' => (clone $this->enrolledQuery())->where('load_type', LoadType::Irregular)->count(),
            'schedules' => $term ? ClassSchedule::query()->where('term_id', $term->id)->count() : 0,
            'documents_this_month' => DocumentIssuance::query()->where('issued_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /** @return array{enrolled: int, assessed: int} enrolled this school year (as registrarCounts) and how many are assessed */
    public function assessmentProgress(): array
    {
        return [
            'enrolled' => (clone $this->enrolledQuery())->count(),
            'assessed' => (clone $this->enrolledQuery())->whereHas('assessment')->count(),
        ];
    }

    /** @return array<string, int> department label => enrolled count (current school year) */
    public function enrolledByDepartment(): array
    {
        $counts = (clone $this->enrolledQuery())
            ->join('grade_levels', 'grade_levels.id', '=', 'enrollments.grade_level_id')
            ->selectRaw('grade_levels.department as department, count(*) as total')
            ->groupBy('grade_levels.department')
            ->pluck('total', 'department');

        return collect(Department::cases())
            ->mapWithKeys(fn (Department $d) => [$d->getLabel() => (int) ($counts[$d->value] ?? 0)])
            ->all();
    }

    /** @return array<string, int> "Jun 2026" => enrollments recorded that month, last $months months */
    public function enrollmentsPerMonth(int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $rows = Enrollment::query()->where('created_at', '>=', $start)->get(['created_at'])
            ->groupBy(fn (Enrollment $e) => $e->created_at->format('Y-m'));

        return collect(range(0, $months - 1))
            ->mapWithKeys(function (int $i) use ($start, $rows) {
                $month = $start->copy()->addMonths($i);

                return [$month->format('M Y') => $rows->get($month->format('Y-m'))?->count() ?? 0];
            })
            ->all();
    }

    /** @return array<int, int> daily enrollments for the last 7 days (sparkline) */
    public function enrollmentsLast7Days(): array
    {
        $rows = Enrollment::query()->where('created_at', '>=', today()->subDays(6))->get(['created_at'])
            ->groupBy(fn (Enrollment $e) => $e->created_at->toDateString());

        return collect(range(6, 0))->map(fn (int $d) => $rows->get(today()->subDays($d)->toDateString())?->count() ?? 0)->all();
    }

    /** @return array{employees: int, pending_leave: int, on_leave_today: int, late_today: int, attendance_today: int} */
    public function hrCounts(): array
    {
        $today = today();

        return [
            'employees' => Employee::query()->active()->count(),
            'pending_leave' => LeaveRequest::query()->where('status', LeaveStatus::Pending)->count(),
            'on_leave_today' => LeaveRequest::query()->where('status', LeaveStatus::Approved)
                ->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->count(),
            'late_today' => AttendanceLog::query()->whereDate('work_date', $today)->where('minutes_late', '>', 0)->count(),
            'attendance_today' => AttendanceLog::query()->whereDate('work_date', $today)->count(),
        ];
    }

    /** Greeting for the time of day. */
    public function greeting(?Carbon $now = null): string
    {
        $hour = ($now ?? now())->hour;

        return match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    /** @return Collection<int, Enrollment> */
    public function recentEnrollments(int $limit = 6): Collection
    {
        return Enrollment::query()->with(['student', 'gradeLevel', 'program', 'section', 'term'])->latest()->limit($limit)->get();
    }
}
