<?php

namespace App\Modules\Faculty\Http\Controllers;

use App\Models\User;
use App\Modules\Faculty\Services\FacultyClassroom;
use App\Modules\Faculty\Services\FacultyGradeSheet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class GradeSheetController
{
    public function __invoke(Request $request, int $classSchedule, FacultyClassroom $classroom, FacultyGradeSheet $sheets): Response
    {
        $teacher = $request->user('faculty');
        abort_unless($teacher instanceof User, 403);

        $class = $classroom->classes($teacher)->with(['subject', 'section.gradeLevel', 'term.schoolYear', 'instructor'])->findOrFail($classSchedule);
        $filename = Str::slug("grade-sheet-{$class->subject->code}-{$class->section->name}-{$class->term->name}").'.pdf';

        return $sheets->pdf($class)->stream($filename);
    }
}
