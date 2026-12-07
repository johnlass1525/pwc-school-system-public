<?php

namespace App\Modules\Registrar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Grades > Grade Sheets Final Report: the printable final grade sheet of a class (verifiers, or its instructor). */
class FinalGradeSheetController extends Controller
{
    public function finalReport(Term $term, Section $section, Subject $subject, GradeSheetService $sheets): Response
    {
        // Grade verifiers print any class; a teacher only the classes assigned to them (Class programs).
        abort_unless($sheets->seesAllClasses(auth()->user()) || $sheets->teaches(auth()->user(), $term->id, $section->id, $subject->id), 403);

        return $sheets->finalReportPdf($term, $section, $subject)
            ->stream(Str::slug("final-grade-sheet-{$subject->code}-{$section->name}-{$term->name}").'.pdf');
    }
}
