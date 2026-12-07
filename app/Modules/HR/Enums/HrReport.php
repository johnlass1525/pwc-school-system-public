<?php

namespace App\Modules\HR\Enums;

use App\Modules\HR\Models\LeaveInterval;
use Illuminate\Validation\Rule;

enum HrReport: string
{
    case Separating = 'separating-employees';
    case Separated = 'separated-employees';
    case Children = 'children';
    case Education = 'education';
    case Trainings = 'trainings';
    case Research = 'research';
    case Offenses = 'offenses';
    case LeaveSummary = 'leave-summary';
    case LeaveApplications = 'leave-applications';
    case Skills = 'skills-language';
    case GovernmentIds = 'government-ids';
    case OfficialBusiness = 'official-business';
    case Supervisory = 'supervisory-listing';
    case EmployeeRelations = 'employee-relations';
    case GroupAffiliations = 'group-affiliations';
    case Demographics = 'demographics';
    case Manpower = 'manpower-stats';

    public function label(): string
    {
        return match ($this) {
            self::Separating => 'Separating Employee Listing',
            self::Separated => 'Separated Employees',
            self::Children => 'Children',
            self::Education => 'Education',
            self::Trainings => 'Trainings',
            self::Research => 'Research',
            self::Offenses => 'Offenses',
            self::LeaveSummary => 'Leave Summary',
            self::LeaveApplications => 'Leave Applications',
            self::Skills => 'Skills / Language',
            self::GovernmentIds => 'SSS / TIN / PAG-IBIG / PERAA',
            self::OfficialBusiness => 'Official Business',
            self::Supervisory => 'Supervisory Listing',
            self::EmployeeRelations => 'Employee Relations',
            self::GroupAffiliations => 'Group Affiliations',
            self::Demographics => 'Demographic Reports',
            self::Manpower => 'Manpower Stats',
        };
    }

    /** @return array<string, string> */
    public function columns(): array
    {
        $employee = ['employee_no' => 'Employee ID', 'employee' => 'Employee', 'department' => 'Office / department'];

        return match ($this) {
            self::Separating, self::Separated => [...$employee, 'position' => 'Position', 'hired_on' => 'Date hired', 'separated_on' => 'Last day', 'status' => 'Separation type'],
            self::Education => [...$employee, 'level' => 'Education level', 'school' => 'School', 'degree' => 'Degree / program', 'major' => 'Major', 'graduated' => 'Year graduated'],
            self::LeaveSummary => [...$employee, 'type' => 'Leave type', 'credits' => 'Credits', 'used' => 'Used', 'pending' => 'Pending', 'available' => 'Available'],
            self::LeaveApplications => [...$employee, 'type' => 'Leave type', 'dates' => 'Leave dates', 'days' => 'Days', 'filed_on' => 'Date filed', 'status' => 'Status'],
            self::GovernmentIds => [...$employee, 'sss' => 'SSS', 'tin' => 'TIN', 'pagibig' => 'Pag-IBIG', 'peraa' => 'PERAA'],
            self::OfficialBusiness => [...$employee, 'dates' => 'OB dates and times', 'duration' => 'Duration', 'purpose' => 'Purpose', 'destination' => 'Destination', 'comments' => 'Comments', 'logout_verified' => 'Logout verified'],
            self::Demographics => ['category' => 'Category', 'group' => 'Group', 'count' => 'Employees', 'share' => 'Share'],
            self::Manpower => ['department' => 'Office / department', 'regular' => 'Regular', 'probationary' => 'Probationary', 'contractual' => 'Contractual', 'part_time' => 'Part-time', 'total' => 'Total'],
            default => [],
        };
    }

    public function isAvailable(): bool
    {
        return $this->columns() !== [];
    }

    public function usesDateRange(): bool
    {
        return in_array($this, [self::Separating, self::Separated, self::LeaveApplications, self::OfficialBusiness], true);
    }

    public function usesEmployeeFilter(): bool
    {
        return ! in_array($this, [self::Demographics, self::Manpower], true);
    }

    public function usesLeaveTypeFilter(): bool
    {
        return in_array($this, [self::LeaveSummary, self::LeaveApplications], true);
    }

    /** @return array<string, int> */
    public function defaults(): array
    {
        return $this === self::LeaveSummary ? ['year' => LeaveInterval::currentYear()] : [];
    }

    /** @return array<string, array> */
    public function filterRules(): array
    {
        return [
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            ...($this->usesEmployeeFilter() ? ['employee_id' => ['nullable', 'integer', 'exists:employees,id']] : []),
            ...($this->usesDateRange() ? [
                'from' => ['nullable', 'date_format:Y-m-d'],
                'through' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ] : []),
            ...($this->usesLeaveTypeFilter() ? ['leave_type_id' => ['nullable', 'integer', 'exists:leave_types,id']] : []),
            ...match ($this) {
                self::LeaveSummary => ['year' => ['required', 'integer', 'between:2000,2100']],
                self::LeaveApplications => ['status' => ['nullable', Rule::enum(LeaveStatus::class)]],
                default => [],
            },
        ];
    }
}
