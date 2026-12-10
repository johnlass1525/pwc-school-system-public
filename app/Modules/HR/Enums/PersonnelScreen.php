<?php

namespace App\Modules\HR\Enums;

enum PersonnelScreen: string
{
    case BatchPrint = 'batch-print';
    case Family = 'family-data';
    case Awards = 'awards';
    case Scholarships = 'scholarships';
    case Licenses = 'licenses';
    case Exams = 'exams';
    case Skills = 'skills';
    case Trainings = 'trainings';
    case Languages = 'languages';
    case Affiliations = 'group-affiliations';
    case Activities = 'extra-activities';
    case Offenses = 'offenses';
    case Relations = 'employee-relations';
    case Rehire = 'rehire';

    public function label(): string
    {
        return match ($this) {
            self::BatchPrint => '201 File (Batch Print)',
            self::Family => "Spouse / Children's Data",
            self::Awards => 'Awards / Citations / Recognitions',
            self::Scholarships => 'Scholarships / Research Works',
            self::Licenses => 'Licenses',
            self::Exams => 'Exams Taken',
            self::Skills => 'Skills',
            self::Trainings => 'Trainings',
            self::Languages => 'Languages',
            self::Affiliations => 'Group Affiliations',
            self::Activities => 'Extra Activities / Services',
            self::Offenses => 'Offenses',
            self::Relations => 'Employee Relations Cases',
            self::Rehire => 'Re-Hire Employee',
        };
    }

    public function permissionKey(): string
    {
        return 'hr.personnel.'.str_replace('-', '_', $this->value);
    }

    public function storesRecords(): bool
    {
        return ! in_array($this, [self::BatchPrint, self::Skills, self::Languages, self::Rehire], true);
    }

    public function editsCompetencies(): bool
    {
        return $this === self::Skills || $this === self::Languages;
    }
}
