<?php

namespace App\Modules\Registrar\Filament\Pages\Grades;

use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeModification as GradeModificationLog;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Grades > Grade Modification: change a student's period grade after its grade sheet was submitted or verified, with
 * the reason and who approved it (e.g. a completed INC or a corrected entry). Every change is listed with the old
 * and new grade; the final grade is recomputed.
 */
class GradeModification extends GradesPage
{
    protected static ?int $navigationSort = 70;

    protected static ?string $navigationLabel = 'Grade Modification';

    protected static ?string $title = 'Grade Modification';

    protected static ?string $slug = 'grades/modification';

    protected static array $permissions = ['registrar.verify_grades'];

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
            View::make('registrar::grades.modification')
                ->viewData(fn () => $this->viewData())
                ->visible(fn () => $this->enrollment() !== null),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('modify')
                ->label('Modify grade')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn () => $this->enrollment() !== null)
                ->modalDescription('The change is logged with the reason and saved to the audit log. The final grade is recomputed.')
                ->schema(fn () => [
                    Select::make('line_id')->label('Subject')->required()
                        ->options(fn () => $this->lines()->mapWithKeys(fn (EnrollmentSubject $l) => [$l->id => "{$l->subject->code} - {$l->subject->name}"])->all()),
                    Select::make('period')->label('Grading period')->required()->options(fn () => $this->periods()),
                    TextInput::make('grade')->label('New grade')->numeric()->required()
                        ->helperText(fn () => ($e = $this->enrollment()) ? app(GradingService::class)->scaleHint($e->gradeLevel->department, $e->term->school_year_id) : null),
                    Textarea::make('reason')->required()->maxLength(255)->placeholder('e.g. INC completed, encoding error'),
                    TextInput::make('approved_by')->label('Approved by')->maxLength(150)->placeholder('e.g. Dean, College of Computer Studies'),
                ])
                ->action(function (array $data, Action $action) {
                    abort_unless(auth()->user()?->can('registrar.verify_grades'), 403);
                    $line = $this->lines()->firstWhere('id', (int) $data['line_id']);
                    try {
                        app(GradeSheetService::class)->modify($line, $data['period'], $data['grade'], $data['reason'], $data['approved_by'] ?? null, auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Grade not changed')->body(collect($e->errors())->flatten()->first())->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Grade modified')->send();
                }),
        ];
    }

    private function enrollment(): ?Enrollment
    {
        $id = $this->data['enrollment_id'] ?? null;

        return $id ? Enrollment::query()->with(['gradeLevel', 'term'])->where('student_id', $this->data['student_id'] ?? 0)->find($id) : null;
    }

    /** @return Collection<int, EnrollmentSubject> the subjects not dropped */
    private function lines(): Collection
    {
        return $this->enrollment()?->subjects()->with(['subject', 'grades', 'enrollment.gradeLevel', 'enrollment.term'])->get()
            ->reject(fn (EnrollmentSubject $l) => (bool) $l->remark?->isDropped())->values() ?? collect();
    }

    /** @return array<string, string> */
    private function periods(): array
    {
        $e = $this->enrollment();

        return $e ? app(GradingService::class)->periods($e->gradeLevel->department, $e->term->school_year_id) : [];
    }

    /** @return array<string, mixed> */
    private function viewData(): array
    {
        $lines = $this->lines();

        return [
            'periods' => $this->periods(),
            'lines' => $lines,
            'usesPoints' => $this->enrollment()?->gradeLevel->department->usesPointScale(),
            'log' => GradeModificationLog::query()->with(['enrollmentSubject.subject', 'modifier'])
                ->whereIn('enrollment_subject_id', $lines->pluck('id'))->latest('id')->get(),
        ];
    }
}
