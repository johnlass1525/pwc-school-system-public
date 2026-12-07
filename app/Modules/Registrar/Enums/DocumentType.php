<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/** Documents that are issued with a control number and logged. Report cards are not logged. */
enum DocumentType: string implements HasLabel
{
    case Transcript = 'transcript';
    case EnrollmentCertificate = 'enrollment_certificate';
    case GoodMoral = 'good_moral';
    case GradeCertification = 'grade_certification';

    public function getLabel(): string
    {
        return match ($this) {
            self::Transcript => 'Transcript of Records',
            self::EnrollmentCertificate => 'Certificate of Enrollment',
            self::GoodMoral => 'Certificate of Good Moral Character',
            self::GradeCertification => 'Certification of Grades',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Transcript => 'TOR',
            self::EnrollmentCertificate => 'COE',
            self::GoodMoral => 'GMC',
            self::GradeCertification => 'COG',
        };
    }

    public function view(): string
    {
        return match ($this) {
            self::Transcript => 'registrar::pdf.transcript',
            self::EnrollmentCertificate => 'registrar::pdf.certificate-enrollment',
            self::GoodMoral => 'registrar::pdf.certificate-good-moral',
            self::GradeCertification => 'registrar::pdf.certificate-grades',
        };
    }

    public function requiresEnrollment(): bool
    {
        return $this === self::EnrollmentCertificate || $this === self::GradeCertification;
    }
}
