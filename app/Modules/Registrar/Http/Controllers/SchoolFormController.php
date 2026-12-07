<?php

namespace App\Modules\Registrar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\SchoolFormService;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** DepEd school forms: SF1 School Register, SF9 Report Card, SF10 Permanent Record (Nursery to Grade 12). */
class SchoolFormController extends Controller
{
    public function __construct(private SchoolFormService $forms) {}

    public function sf1(Section $section, Term $term): Response
    {
        abort_unless($this->canPrint(), 403);
        abort_if($section->gradeLevel->department === Department::College, 404);

        return $this->forms->sf1Pdf($section, $term)->stream(Str::slug("sf1-{$section->label}-{$term->name}").'.pdf');
    }

    public function sf9(Enrollment $enrollment): Response
    {
        abort_unless($this->canPrint(), 403);
        abort_if($enrollment->gradeLevel->department === Department::College, 404);

        return $this->forms->sf9Pdf($enrollment)
            ->stream(Str::slug("sf9-{$enrollment->student->student_no}-{$enrollment->term->name}").'.pdf');
    }

    public function sectionSf9(Section $section, Term $term): Response
    {
        abort_unless($this->canPrint(), 403);
        abort_if($section->gradeLevel->department === Department::College, 404);

        return $this->forms->sectionSf9Pdf($section, $term)->stream(Str::slug("sf9-{$section->label}-{$term->name}").'.pdf');
    }

    public function sf10(Student $student, string $level): Response
    {
        abort_unless(auth()->user()->can('registrar.documents'), 403);
        abort_unless(array_key_exists($level, SchoolFormService::LEVELS), 404);

        return $this->forms->sf10Pdf($student, $level)->stream(Str::slug("sf10-{$level}-{$student->student_no}").'.pdf');
    }

    private function canPrint(): bool
    {
        $user = auth()->user();

        return $user->can('registrar.grades') || $user->can('registrar.documents');
    }
}
