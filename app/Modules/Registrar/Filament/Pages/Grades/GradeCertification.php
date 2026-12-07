<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Filament\Actions\IssueDocumentAction;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\ReportCardService;
use App\Modules\Students\Models\Student;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Grades > Grade Certification: the Certification of Grades of a student for a school year / semester (final grades
 * and the general average), issued with a control number and logged under Issued documents.
 */
class GradeCertification extends GradesPage
{
    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Grade Certification';

    protected static ?string $title = 'Grade Certification';

    protected static ?string $slug = 'grades/certification';

    protected static array $permissions = ['registrar.documents'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->columns(2)->schema([self::studentSelect(), self::enrollmentSelect()]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.certification')
                ->viewData(fn () => ['card' => app(ReportCardService::class)->build($this->enrollment()), 'unverified' => $this->unverified()])
                ->visible(fn () => $this->enrollment() !== null),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            IssueDocumentAction::make(DocumentType::GradeCertification, fn () => $this->enrollment()->student, fn () => $this->enrollment())
                ->label('Issue Certification of Grades')
                ->visible(fn () => $this->enrollment() !== null && (bool) auth()->user()?->can('create', DocumentIssuance::class)),
        ];
    }

    private function enrollment(): ?Enrollment
    {
        $id = $this->data['enrollment_id'] ?? null;

        return $id ? Enrollment::query()->where('student_id', $this->data['student_id'] ?? 0)->find($id) : null;
    }

    /** @return array<int, string> subject codes whose grade sheets are not all verified yet */
    private function unverified(): array
    {
        $enrollment = $this->enrollment();
        if (! $enrollment) {
            return [];
        }
        $service = app(GradeSheetService::class);
        $periods = array_keys(app(GradingService::class)->periods($enrollment->gradeLevel->department, $enrollment->term->school_year_id));

        return $enrollment->subjects()->with(['subject', 'enrollment'])->get()
            ->reject(fn (EnrollmentSubject $l) => (bool) $l->remark?->isDropped())
            ->filter(fn (EnrollmentSubject $l) => collect($periods)->contains(fn (string $p) => $service->sheetFor($l, $p)?->status !== GradeSheetStatus::Verified))
            ->map(fn (EnrollmentSubject $l) => $l->subject->code)->values()->all();
    }
}
