<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Students\Models\StudentRecruitment;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Admission > Student's Info Mgmt > Recruitment Info: how a student came to the school (how they learned of it, who
 * recruited them, when). One record per student; listed on Search > Recruitment Listing. Audited.
 */
class RecruitmentInfo extends AdmissionDropdownPage
{
    use PicksStudent;

    protected static ?string $navigationParentItem = "Student's Info Mgmt";

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Recruitment Info';

    protected static ?string $title = 'Recruitment Info';

    protected static ?string $slug = 'admission/recruitment-info';

    protected static string $permission = 'students.update';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->data['student_id'] = request()->integer('student') ?: null;
        $this->loadRecord();
    }

    private function loadRecord(): void
    {
        $record = ($id = $this->data['student_id'] ?? null) ? StudentRecruitment::query()->where('student_id', $id)->first() : null;
        $this->form->fill([
            'student_id' => $this->data['student_id'] ?? null,
            ...($record?->only(['source', 'recruiter_type', 'recruited_by', 'remarks']) ?? []),
            'recruited_on' => $record?->recruited_on?->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            $this->studentSelect()->afterStateUpdated(fn () => $this->loadRecord()),
            Section::make('Recruitment')
                ->visible(fn () => $this->student() !== null)
                ->description(fn () => ($s = $this->student()) ? trim("{$s->student_no} {$s->full_name} · ".($s->program?->code ?? $s->gradeLevel?->name ?? '')) : null)
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        Select::make('source')->label('How the student learned of the school')->options(StudentRecruitment::SOURCES)->required(),
                        DatePicker::make('recruited_on')->label('Date recruited')->maxDate(today()),
                        Select::make('recruiter_type')->label('Recruited by (type)')->options(StudentRecruitment::RECRUITER_TYPES),
                        TextInput::make('recruited_by')->label('Recruiter name')->maxLength(150),
                        TextInput::make('remarks')->maxLength(255)->columnSpanFull(),
                    ]),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('save')->label('Save recruitment info')->icon(Heroicon::OutlinedCheck)->action(fn () => $this->save()),
            ])->visible(fn () => $this->student() !== null),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        abort_unless($this->student() !== null, 404);

        StudentRecruitment::query()->withTrashed()->updateOrCreate(['student_id' => $data['student_id']], [
            'source' => $data['source'], 'recruiter_type' => $data['recruiter_type'] ?? null, 'recruited_by' => $data['recruited_by'] ?? null,
            'recruited_on' => $data['recruited_on'] ?? null, 'remarks' => $data['remarks'] ?? null, 'encoded_by' => auth()->id(), 'deleted_at' => null,
        ]);
        Notification::make()->success()->title('Recruitment info saved')->send();
    }
}
