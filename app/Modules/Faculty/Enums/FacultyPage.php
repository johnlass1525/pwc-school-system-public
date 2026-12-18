<?php

namespace App\Modules\Faculty\Enums;

use Filament\Support\Icons\Heroicon;

enum FacultyPage: string
{
    case Syllabus = 'syllabus';
    case LessonPlan = 'lesson-plan';
    case Assignments = 'assignments-homeworks';
    case Attendance = 'attendance';
    case Grades = 'grade-sheets';
    case FinalGrades = 'grade-sheets-final-report';
    case Transcript = 'unofficial-tor';
    case Checklist = 'check-list';
    case AcademicAchievements = 'academic-achievements';
    case Fieldwork = 'fieldwork-ojt-profile';
    case NonAcademicAchievements = 'non-academic-achievements';
    case EncodeReferral = 'encode-student-referral';
    case Referrals = 'list-of-student-referrals';

    /** The Administration sidebar module that links the Faculty Portal pages for teachers. */
    public const MODULE = 'Faculty';

    public const CLASS_MANAGEMENT = 'Class Management';

    public const STUDENT_PERFORMANCE = 'Student’s Performance';

    public const STUDENT_REFERRAL = 'Student’s Referral';

    public function label(): string
    {
        return match ($this) {
            self::Syllabus => 'Syllabus',
            self::LessonPlan => 'Lesson Plan',
            self::Assignments => 'Assignments/Homeworks',
            self::Attendance => 'Attendance',
            self::Grades => 'Grade Sheets',
            self::FinalGrades => 'Grade Sheets Final Report',
            self::Transcript => 'Unofficial TOR',
            self::Checklist => 'Check List',
            self::AcademicAchievements => 'Academic Achievements',
            self::Fieldwork => 'Fieldwork/OJT Profile',
            self::NonAcademicAchievements => 'Non-academic Achievements',
            self::EncodeReferral => 'Encode Student Referral',
            self::Referrals => 'List of Student Referrals',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Syllabus, self::LessonPlan, self::Assignments, self::Attendance, self::Grades, self::FinalGrades => self::CLASS_MANAGEMENT,
            self::EncodeReferral, self::Referrals => self::STUDENT_REFERRAL,
            default => self::STUDENT_PERFORMANCE,
        };
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Syllabus => Heroicon::OutlinedBookOpen,
            self::LessonPlan => Heroicon::OutlinedCalendarDays,
            self::Assignments => Heroicon::OutlinedPencilSquare,
            self::Attendance => Heroicon::OutlinedCheckCircle,
            self::Grades => Heroicon::OutlinedDocumentChartBar,
            self::FinalGrades => Heroicon::OutlinedPresentationChartLine,
            self::Transcript => Heroicon::OutlinedDocumentText,
            self::Checklist => Heroicon::OutlinedClipboardDocumentList,
            self::AcademicAchievements => Heroicon::OutlinedAcademicCap,
            self::Fieldwork => Heroicon::OutlinedBriefcase,
            self::NonAcademicAchievements => Heroicon::OutlinedTrophy,
            self::EncodeReferral => Heroicon::OutlinedChatBubbleLeftRight,
            self::Referrals => Heroicon::OutlinedQueueList,
        };
    }

    public function recordKind(): ?self
    {
        return match ($this) {
            self::Syllabus, self::LessonPlan, self::Assignments, self::AcademicAchievements,
            self::Fieldwork, self::NonAcademicAchievements, self::EncodeReferral => $this,
            self::Referrals => self::EncodeReferral,
            default => null,
        };
    }

    public function selectsStudent(): bool
    {
        return $this->group() === self::STUDENT_PERFORMANCE || $this === self::EncodeReferral;
    }
}
