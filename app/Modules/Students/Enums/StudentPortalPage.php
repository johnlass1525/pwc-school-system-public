<?php

namespace App\Modules\Students\Enums;

use Filament\Support\Icons\Heroicon;

enum StudentPortalPage: string
{
    case Enrollment = 'enrollment';
    case Ledger = 'ledger';
    case PeriodicDues = 'periodic-dues';
    case Checklist = 'check-list';
    case ClassAssignment = 'class-assignment';
    case ClassAttendance = 'class-attendance';
    case CampusAttendance = 'campus-attendance';
    case Awards = 'awards-achievements';
    case Fieldwork = 'field-work-ojt';
    case Grades = 'grading-per-exam-period';

    public const ACCOUNT = 'Student Account';

    public const PERFORMANCE = 'Academic Performance';

    public function label(): string
    {
        return match ($this) {
            self::Enrollment => 'Enrollment',
            self::Ledger => 'Ledger',
            self::PeriodicDues => 'Periodic Dues',
            self::Checklist => 'Check List',
            self::ClassAssignment => 'Class Assignment',
            self::ClassAttendance => 'Class Attendance',
            self::CampusAttendance => 'Campus Attendance',
            self::Awards => 'Awards/Achievements',
            self::Fieldwork => 'Field Work Profile/OJT',
            self::Grades => 'Grading Per Exam Period',
        };
    }

    public function group(): ?string
    {
        return match ($this) {
            self::Enrollment => null,
            self::Ledger, self::PeriodicDues => self::ACCOUNT,
            default => self::PERFORMANCE,
        };
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Enrollment => Heroicon::OutlinedAcademicCap,
            self::Ledger => Heroicon::OutlinedBookOpen,
            self::PeriodicDues => Heroicon::OutlinedReceiptPercent,
            self::Checklist => Heroicon::OutlinedClipboardDocumentList,
            self::ClassAssignment => Heroicon::OutlinedCalendarDays,
            self::ClassAttendance => Heroicon::OutlinedCheckCircle,
            self::CampusAttendance => Heroicon::OutlinedIdentification,
            self::Awards => Heroicon::OutlinedTrophy,
            self::Fieldwork => Heroicon::OutlinedBriefcase,
            self::Grades => Heroicon::OutlinedDocumentChartBar,
        };
    }

    public function usesSelectedEnrollment(): bool
    {
        return in_array($this, [self::Enrollment, self::Ledger, self::PeriodicDues, self::ClassAssignment, self::ClassAttendance, self::Grades], true);
    }
}
