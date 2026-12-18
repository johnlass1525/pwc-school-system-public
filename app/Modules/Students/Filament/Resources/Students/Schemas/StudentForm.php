<?php

namespace App\Modules\Students\Filament\Resources\Students\Schemas;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use App\Support\Forms\YearSemesterPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class StudentForm
{
    /** The curriculum class: Senior High from the last school (Private / Public), college from Regular / Evening. */
    private static function schedule(Get $get): ClassSchedule
    {
        if (self::isSeniorHigh($get('program_id'))) {
            $public = $get('public_school');
            if ($public === null) { // not on the form (editing): keep the current curriculum's class
                $current = ClassSchedule::tryFrom((string) ($get('class_schedule') instanceof ClassSchedule ? $get('class_schedule')->value : $get('class_schedule')));

                return in_array($current, [ClassSchedule::Private, ClassSchedule::Public], true) ? $current : ClassSchedule::Private;
            }

            return filter_var($public, FILTER_VALIDATE_BOOLEAN) ? ClassSchedule::Public : ClassSchedule::Private;
        }

        $state = $get('class_schedule');

        return $state instanceof ClassSchedule ? $state : (ClassSchedule::tryFrom((string) $state) ?? ClassSchedule::Regular);
    }

    private static function isSeniorHigh(mixed $programId): bool
    {
        return filled($programId) && Program::query()->find($programId)?->department === Department::SeniorHigh;
    }

    private static function entry(Get $get): ?EntryStatus
    {
        $state = $get('entry_status');

        return $state instanceof EntryStatus ? $state : EntryStatus::tryFrom((string) $state);
    }

    /**
     * The course has curricula of a second class (Evening for college, Public for Senior High), so the curriculum list
     * is narrowed to the student's class. Only college shows the Regular / Evening choice; Senior High follows the
     * last school (Private / Public).
     */
    private static function programHasEvening(mixed $programId): bool
    {
        return filled($programId)
            && Curriculum::query()->where('program_id', $programId)->whereIn('class_schedule', [ClassSchedule::Evening, ClassSchedule::Public])->exists();
    }

    /**
     * Curriculum dropdown: just the curriculum year ("2025-2026"), plus the major when the course has majors.
     *
     * @return array<int, string>
     */
    private static function curriculumYearOptions(Get $get, ?Student $record): array
    {
        if (! $get('program_id')) {
            return [];
        }

        return Curriculum::query()
            ->where('program_id', $get('program_id'))
            ->when(self::programHasEvening($get('program_id')), fn ($q) => $q->where('class_schedule', self::schedule($get)))
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $record?->curriculum_id))
            ->orderByDesc('effective_school_year')
            ->get()
            ->mapWithKeys(fn (Curriculum $c) => [
                $c->id => ($c->effective_school_year ?? $c->name).($c->major ? " (major in {$c->major})" : ''),
            ])
            ->all();
    }

    private static function pickDefaultCurriculum(Get $get, Set $set): void
    {
        $set('curriculum_id', $get('program_id') ? Curriculum::latestFor((int) $get('program_id'), self::schedule($get))?->id : null);
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Personal information')
                    ->columnSpan(2)
                    ->columns(4)
                    ->schema([
                        // Registration: typing the name lists the students already in the system, so no one is registered twice.
                        TextInput::make('last_name')->required()->maxLength(100)->columnSpan(2)
                            ->live(debounce: 400, condition: fn (string $operation): bool => $operation === 'create')
                            ->autocomplete(false),
                        TextInput::make('first_name')->required()->maxLength(100)->columnSpan(2)
                            ->live(debounce: 400, condition: fn (string $operation): bool => $operation === 'create')
                            ->autocomplete(false),
                        View::make('students::existing-students')
                            ->viewData(fn (Get $get): array => [
                                'matches' => app(StudentService::class)->similarNames($get('last_name'), $get('first_name')),
                            ])
                            ->visible(fn (string $operation, Get $get): bool => $operation === 'create'
                                && app(StudentService::class)->similarNames($get('last_name'), $get('first_name'), 1)->isNotEmpty())
                            ->columnSpanFull(),
                        TextInput::make('middle_name')->maxLength(100)->columnSpan(2),
                        TextInput::make('suffix')->maxLength(10)->placeholder('Jr., III'),
                        Select::make('sex')->options(Sex::class)->required(),
                        DatePicker::make('birthdate')->maxDate(now())->columnSpan(2),
                        TextInput::make('birthplace')->label('Place of birth')->maxLength(150)->placeholder('Davao City')->columnSpan(2),
                        TextInput::make('nationality')
                            ->maxLength(60)
                            ->placeholder('Filipino')
                            ->datalist(['Filipino', 'American', 'Chinese', 'Indian', 'Indonesian', 'Japanese', 'Korean', 'Nigerian'])
                            ->helperText('Leave blank for Filipino.')
                            ->columnSpan(2),
                        TextInput::make('lrn')
                            ->label('LRN')
                            ->helperText('12-digit DepEd Learner Reference Number')
                            ->regex('/^\d{12}$/')
                            ->unique(ignoreRecord: true)
                            ->columnSpan(2),
                    ]),

                Section::make('Record')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('student_no')
                            ->label('Student no.')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Temporary ID issued on save; official number on enrollment'),
                        Select::make('status')
                            ->options(StudentStatus::class)
                            ->default(StudentStatus::Active)
                            ->required()
                            ->hiddenOn('create'),
                        FileUpload::make('photo_path')
                            ->label('Photo')
                            ->image()
                            ->avatar()
                            ->disk('public')
                            ->directory('student-photos')
                            ->maxSize(2048),
                    ]),

                Section::make('Contact')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('address')->maxLength(255)->columnSpanFull()
                            ->helperText('Full address. For the DepEd forms (SF1) also fill in the parts below.'),
                        TextInput::make('house_street')->label('House # / Street / Sitio / Purok')->maxLength(150),
                        TextInput::make('barangay')->maxLength(100),
                        TextInput::make('city')->label('Municipality / City')->maxLength(100),
                        TextInput::make('province')->maxLength(100),
                        TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30),
                        TextInput::make('email')->email()->maxLength(255),
                    ]),

                // Senior High strand / College course and the curriculum version the student follows.
                Section::make('Course and curriculum')
                    ->description(fn (string $operation) => $operation === 'edit'
                        ? 'Part of the school record: change it under Admission > Change critical info.'
                        : 'For Senior High and College students. Leave empty for Nursery to Grade 10.')
                    ->columnSpan(1)
                    ->disabledOn('edit')
                    ->schema([
                        Select::make('program_id')
                            ->label('Course / strand')
                            ->options(fn (?Student $record) => CurriculumResource::programOptions($record?->program_id))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::pickDefaultCurriculum($get, $set)),
                        // Regular or Evening set of the course; only used to narrow the curriculum list.
                        ToggleButtons::make('class_schedule')
                            ->label('Class')
                            ->options(ClassSchedule::optionsFor(Department::College))
                            ->enum(ClassSchedule::class)
                            ->default(ClassSchedule::Regular->value)
                            ->inline()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (ToggleButtons $component, ?Student $record) => $record?->curriculum
                                ? $component->state($record->curriculum->class_schedule->value) : null)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::pickDefaultCurriculum($get, $set))
                            ->visible(fn (Get $get) => self::programHasEvening($get('program_id')) && ! self::isSeniorHigh($get('program_id'))),
                        Select::make('curriculum_id')
                            ->label('Curriculum year')
                            ->options(fn (Get $get, ?Student $record) => self::curriculumYearOptions($get, $record))
                            ->required(fn (Get $get) => filled($get('program_id')))
                            ->visible(fn (Get $get) => filled($get('program_id')))
                            ->helperText('Defaults to the newest curriculum open to new students.'),
                    ]),

                // How the student enters the school. Changed later only via Admission > Change critical info.
                Section::make('Admission')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 3])
                    ->visibleOn('create')
                    ->schema([
                        ToggleButtons::make('entry_status')
                            ->label('Entry status')
                            ->options(EntryStatus::class)
                            ->default(EntryStatus::New->value)
                            ->inline()
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        Select::make('grade_level_id')
                            ->label('Year level')
                            ->placeholder('Set when enrolled')
                            ->options(fn (Get $get) => GradeLevel::query()
                                ->when($get('program_id'), fn ($q, $id) => $q->where('department', Program::query()->whereKey($id)->value('department')))
                                ->orderBy('sort_order')->pluck('name', 'id')),
                        ToggleButtons::make('regularity')
                            ->options(Regularity::class)
                            ->default(Regularity::Regular->value)
                            ->inline()
                            ->required(),
                        DatePicker::make('admitted_on')->label('Date admitted')->default(now()),
                        ...YearSemesterPicker::tap(YearSemesterPicker::make('entry_term_id', YearSemesterPicker::terms(), 'Admitted in (semester)'),
                            fn (Select $term) => $term->default(fn () => Term::query()->where('enrollment_open', true)
                                ->whereHas('schoolYear', fn ($q) => $q->where('is_current', true))
                                ->orderByRaw("case when type = 'full_year' then 1 else 0 end")->value('id'))),
                        TextInput::make('last_school')->label('Last school attended')->maxLength(255),
                        TextInput::make('last_school_year')->label('S.Y. last attended')->placeholder('2024-2025')->maxLength(20),
                        ToggleButtons::make('public_school')
                            ->label('Last school')
                            ->boolean(trueLabel: 'Public', falseLabel: 'Private')
                            ->icons([])
                            ->default(false)
                            ->inline()
                            ->live()
                            // Senior High: the Private / Public curriculum of the strand follows the last school.
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::isSeniorHigh($get('program_id')) ? self::pickDefaultCurriculum($get, $set) : null)
                            ->helperText('Senior High: Public = the Public curriculum and the "(Public)" fees (SHS voucher); Private = the Private curriculum and regular fees.'),
                        TextInput::make('previous_course')->label('Previous course / strand')->maxLength(255)
                            ->visible(fn (Get $get) => in_array(self::entry($get), [EntryStatus::Transferee, EntryStatus::SecondCourser, EntryStatus::Shiftee, EntryStatus::CrossEnrollee, EntryStatus::Returnee], true)),
                    ]),

                // Printed on the DepEd school forms: SF1 School Register and SF10 Permanent Record.
                Section::make('DepEd learner information')
                    ->description('For Nursery to Grade 12: printed on SF1 (School Register) and SF10 (Permanent Record).')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 4])
                    ->collapsible()
                    ->schema([
                        TextInput::make('mother_tongue')->label('Mother tongue')->maxLength(60)
                            ->datalist(['Bisaya / Binisaya', 'Cebuano', 'Tagalog', 'Filipino', 'English', 'Hiligaynon', 'Ilocano', 'Maguindanaon', 'Tausug']),
                        TextInput::make('ethnic_group')->label('IP (ethnic group)')->maxLength(60)->helperText('Only for Indigenous Peoples learners.'),
                        TextInput::make('religion')->maxLength(60)
                            ->datalist(['Roman Catholic', 'Christian', 'Islam', 'Iglesia ni Cristo', 'Seventh-day Adventist', 'Born Again Christian']),
                        TextInput::make('last_school_deped_id')->label('Last school: DepEd school ID')->maxLength(20),
                        TextInput::make('last_school_address')->label('Last school: address')->maxLength(255)->columnSpan(['md' => 2]),
                        TextInput::make('last_school_average')->label('General average there')->numeric()->minValue(60)->maxValue(100),
                        DatePicker::make('last_school_completed_on')->label('Date of completion / graduation')->maxDate(now()),
                    ]),

                // Guardians are entered here only when registering; afterwards use the Guardians tab.
                Section::make('Parents / guardians')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        Repeater::make('guardians')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Add parent / guardian')
                            ->schema([
                                Grid::make(6)->schema([
                                    TextInput::make('last_name')->required()->maxLength(100)->columnSpan(2),
                                    TextInput::make('first_name')->required()->maxLength(100)->columnSpan(2),
                                    Select::make('relationship')
                                        ->options(GuardianRelationship::class)
                                        ->required()
                                        ->columnSpan(2),
                                    TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30)->columnSpan(2),
                                    TextInput::make('occupation')->maxLength(100)->columnSpan(2),
                                    Toggle::make('is_primary')->label('Primary contact')->inline(false),
                                ]),
                            ]),
                    ]),
            ]);
    }
}
