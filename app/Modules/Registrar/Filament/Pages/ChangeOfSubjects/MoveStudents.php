<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Section as SectionModel;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Change of Subjects > Move Students: move enrolled students from one section to another of the same school year,
 * year level, course and type, if it has room (ChangeOfSubjectsService::moveStudents).
 */
class MoveStudents extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Change of Subjects';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Move Students';

    protected static ?string $title = 'Change of subjects: move students';

    protected static ?string $slug = 'move-students';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->form->fill(['from_section_id' => null, 'to_section_id' => null, 'enrollment_ids' => [], 'reason' => null]);
    }

    private function term(Get $get): ?Term
    {
        return $get('term_id') ? Term::query()->find($get('term_id')) : null;
    }

    private function from(Get $get): ?SectionModel
    {
        return $get('from_section_id') ? SectionModel::query()->find($get('from_section_id')) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()),
                fn (Select $term) => $term->required()->live()->afterStateUpdated(fn (Set $set) => $set('from_section_id', null))),
            Section::make('Move')->columnSpanFull()->columns(['default' => 1, 'md' => 2])
                ->visible(fn (Get $get) => $this->term($get) !== null)
                ->schema([
                    Select::make('from_section_id')->label('From section')
                        ->options(fn (Get $get) => ($term = $this->term($get)) ? SectionModel::query()->with('gradeLevel')
                            ->whereHas('enrollments', fn ($e) => $e->where('term_id', $term->id)->where('status', EnrollmentStatus::Enrolled))
                            ->orderBy('name')->get()->mapWithKeys(fn (SectionModel $s) => [$s->id => "{$s->name} ({$s->typeLabel()}) · {$s->enrolledCount($term)} students"])->all() : [])
                        ->searchable()->required()->live()
                        ->afterStateUpdated(function (Set $set) {
                            $set('to_section_id', null);
                            $set('enrollment_ids', []);
                        }),
                    Select::make('to_section_id')->label('To section')
                        ->options(fn (Get $get) => ($from = $this->from($get)) && ($term = $this->term($get)) ? SectionModel::query()
                            ->where('school_year_id', $from->school_year_id)->where('grade_level_id', $from->grade_level_id)
                            ->where('is_block', $from->is_block)->whereKeyNot($from->id)
                            ->when($from->program_id, fn ($q) => $q->where(fn ($p) => $p->whereNull('program_id')->orWhere('program_id', $from->program_id)))
                            ->orderBy('name')->get()->mapWithKeys(fn (SectionModel $s) => [$s->id => "{$s->name} · {$s->enrolledCount($term)} / {$s->capacity}"])->all() : [])
                        ->helperText('Sections of the same year level, course and type (block / non-block).')
                        ->required(),
                    CheckboxList::make('enrollment_ids')->label('Students to move')
                        ->options(fn (Get $get) => ($from = $this->from($get)) && ($term = $this->term($get)) ? Enrollment::query()->with('student')
                            ->where('section_id', $from->id)->where('term_id', $term->id)->where('status', EnrollmentStatus::Enrolled)->get()
                            ->sortBy(fn (Enrollment $e) => $e->student->full_name)
                            ->mapWithKeys(fn (Enrollment $e) => [$e->id => "{$e->student->student_no} - {$e->student->full_name}"])->all() : [])
                        ->bulkToggleable()->columns(2)->required()->columnSpanFull(),
                    Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(150)->rows(2)->columnSpanFull()
                        ->placeholder('e.g. section dissolved; balancing class sizes'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('move')
                ->footer([Actions::make([
                    Action::make('move')->label('Move students')->icon(Heroicon::OutlinedArrowRightCircle)->submit('move'),
                ])]),
        ]);
    }

    public function move(ChangeOfSubjectsService $service): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $from = SectionModel::query()->findOrFail($data['from_section_id']);
        $to = SectionModel::query()->findOrFail($data['to_section_id']);

        try {
            $moved = $service->moveStudents($from, $to, Enrollment::query()->where('term_id', $data['term_id'])->whereIn('id', $data['enrollment_ids'])->pluck('id')->all(), $data['reason']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        Notification::make()->success()->title("{$moved} student(s) moved from {$from->name} to {$to->name}")->send();
        $this->data['enrollment_ids'] = [];
        $this->data['reason'] = null;
    }
}
