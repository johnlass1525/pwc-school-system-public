<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Services\FacultyEvaluationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class FacultyEvaluationReportController
{
    public function show(FacultyEvaluation $evaluation, FacultyEvaluationService $service): View
    {
        abort_unless(FacultyEvaluationResource::canAccess(), 403);
        Gate::authorize('view', $evaluation);

        $evaluation->load(['instructor', 'subject', 'section', 'term']);

        return view('hr::evaluation.results', [
            'evaluation' => $evaluation,
            'questionnaire' => $evaluation->questionnaire(),
            ...$service->results($evaluation),
        ]);
    }
}
