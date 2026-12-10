<?php

namespace App\Modules\Registrar\Filament;

use App\Modules\Accounts\Filament\Resources\Users\UserResource;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirements;
use App\Modules\Registrar\Filament\Pages\Admission\AdmissionRequirementsReport;
use App\Modules\Registrar\Filament\Pages\Admission\CopyRequirements;
use App\Modules\Registrar\Filament\Pages\Admission\StudentAdmission;
use App\Modules\Registrar\Filament\Pages\CrossEnroleeGradeEncoding;
use App\Modules\Registrar\Filament\Pages\EntranceDataPage;
use App\Modules\Registrar\Filament\Pages\Graduates\CandidatesForGraduation;
use App\Modules\Registrar\Filament\Pages\Graduates\GraduatesManagement;
use App\Modules\Registrar\Filament\Pages\Graduates\SearchGraduateRecords;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentDataManagement;
use App\Modules\Registrar\Filament\Pages\OldStudentData\OldStudentGradeEncoding;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesRecords;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\CandidatesTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ChedEnrolmentBilling;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ConfirmEnrollment;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\GradeEncodingStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MessageSystem;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\MultipleRemarksEncoding;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\OfficialTranscripts;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\PromotionalReport;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\ResidencyStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SchoolsAccredited;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\SecondCourseInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsInfo;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\StudentsPerGradeStatus;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TesdaReports;
use App\Modules\Registrar\Filament\Pages\RegistrarReports\TopStudents;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentLists;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentSummary;
use App\Modules\Registrar\Filament\Pages\StudentCourseEvaluation;
use App\Modules\Registrar\Filament\Pages\SubjectUnitsCreditation;
use App\Modules\Registrar\Filament\Pages\TransfereeInfoMaintenance;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\DocumentIssuanceResource;
use App\Support\Filament\SidebarSection;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

/**
 * The Registrar menu laid out like the old system's REGISTRAR MANAGEMENT menu. Curriculum and Grades are dropdowns of
 * their own pages (InSidebarSection); this adds the rest in the old order: single pages and dropdowns that link to
 * the pages already built, with the old pages not built yet shown greyed out (only to account administrators, like
 * System Administration). Registered by DocumentIssuanceResource.
 */
final class RegistrarMenu
{
    public const GROUP = 'Registrar';

    /** @var array<string, array{int, Heroicon, class-string<Page>, list<class-string<Page>>}> single pages => sort, icon, page, other pages it is active on */
    private const PAGES = [
        'Old Student Data Mgmt' => [40, Heroicon::OutlinedArchiveBox, OldStudentDataManagement::class, [OldStudentGradeEncoding::class]],
        'Entrance Data' => [50, Heroicon::OutlinedClipboardDocumentList, EntranceDataPage::class, []],
        'Transferee Info Maintenance' => [70, Heroicon::OutlinedArrowRightEndOnRectangle, TransfereeInfoMaintenance::class, []],
        'Cross-Enrolee Grade Encoding' => [80, Heroicon::OutlinedPencilSquare, CrossEnroleeGradeEncoding::class, []],
        'Subject Units Creditation' => [90, Heroicon::OutlinedCalculator, SubjectUnitsCreditation::class, []],
        'Second Course Info Mgmt' => [100, Heroicon::OutlinedRectangleStack, SecondCourseInfo::class, []],
        'Residency Status' => [110, Heroicon::OutlinedClock, ResidencyStatus::class, []],
        'Student Course Evaluation' => [120, Heroicon::OutlinedClipboardDocumentCheck, StudentCourseEvaluation::class, []],
        'Top Students' => [170, Heroicon::OutlinedTrophy, TopStudents::class, []],
    ];

    /** @return list<NavigationItem> */
    public static function navigationItems(): array
    {
        $showUnavailable = UserResource::canAccess();

        $pages = [];
        foreach (self::PAGES as $label => [$sort, $icon, $page, $alsoActiveOn]) {
            $item = NavigationItem::make($label)->group(self::GROUP)->icon($icon)->sort($sort);
            if ($page::canAccess()) {
                $routes = array_map(fn (string $class) => $class::getRouteName(), [$page, ...$alsoActiveOn]);
                $pages[] = $item->url($page::getUrl())->isActiveWhen(fn (): bool => original_request()->routeIs(...$routes));
            } elseif ($showUnavailable) {
                // Filament drops items without a URL; the sidebar shows this one greyed out, without the link.
                $pages[] = $item->url('#')->extraAttributes(['data-sidebar-unavailable' => true]);
            }
        }

        return array_values(array_filter([
            ...$pages,
            self::section('Subject Accreditation', [
                'Schools Accredited' => self::link(SchoolsAccredited::class),
            ], $showUnavailable),
            self::section('TOR Encoding', [
                'Multiple Remarks Encoding' => self::link(MultipleRemarksEncoding::class),
            ], $showUnavailable),
            self::section('ID Validation', [
                'Confirm Enrollment and Print Reg Form' => self::link(ConfirmEnrollment::class),
            ], $showUnavailable),
            self::section('Graduates', [
                'Graduates Management' => self::link(GraduatesManagement::class),
                'Candidates for Graduation' => self::link(CandidatesForGraduation::class),
                'Search Records' => self::link(SearchGraduateRecords::class),
            ], $showUnavailable),
            self::section('Registrar Reports', [
                'Message System' => self::link(MessageSystem::class),
                'Enrollment List' => self::link(EnrollmentLists::class),
                'Enrollment Reports' => self::link(EnrollmentSummary::class),
                'Certificate of Enrolment and Billing (CHED)' => self::link(ChedEnrolmentBilling::class),
                'TESDA Reports' => self::link(TesdaReports::class),
                'Promotional Report' => self::link(PromotionalReport::class),
                'Records of Candidate for Graduation' => self::link(CandidatesRecords::class),
                'Official Transcript of Records of Candidate for Graduation' => self::link(CandidatesTranscripts::class),
                'Official Transcript of Records' => self::link(OfficialTranscripts::class),
                'List of Students Per Grades Status' => self::link(StudentsPerGradeStatus::class),
                'Grade Encoding Status' => self::link(GradeEncodingStatus::class),
                'Students Info from GSPIS' => self::link(StudentsInfo::class),
                'Issued documents' => DocumentIssuanceResource::canAccess() ? DocumentIssuanceResource::getUrl() : null,
            ], $showUnavailable),
            self::section('Admission Requirements', [
                'Admission Requirements' => self::link(AdmissionRequirements::class),
                'Student Admission' => self::link(StudentAdmission::class),
                'Copy Requirements' => self::link(CopyRequirements::class),
                'Admission Requirements Report' => self::link(AdmissionRequirementsReport::class),
            ], $showUnavailable),
        ]));
    }

    /** @param  class-string<Page>  $page */
    private static function link(string $page): ?string
    {
        return $page::canAccess() ? $page::getUrl() : null;
    }

    private static function section(string $key, array $links, bool $showUnavailable): ?NavigationItem
    {
        if (! $showUnavailable) {
            $links = array_filter($links);
        }
        if ($links === []) {
            return null;
        }

        $items = [];
        foreach ($links as $label => $url) {
            $items[] = NavigationItem::make($label)->url($url)
                ->activeWhen(fn (): bool => $url !== null && self::isActive($label, $url));
        }

        return SidebarSection::parent($key)->childItems($items);
    }

    private static function isActive(string $label, string $url): bool
    {
        $request = original_request();

        return match ($label) {
            'Issued documents' => $request->routeIs(DocumentIssuanceResource::getRouteBaseName().'.*'),
            default => $request->url() === $url,
        };
    }
}
