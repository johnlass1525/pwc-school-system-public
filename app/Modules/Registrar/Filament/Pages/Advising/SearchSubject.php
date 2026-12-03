<?php

namespace App\Modules\Registrar\Filament\Pages\Advising;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Support\Filament\InSidebarSection;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Advising & Scheduling > Search Subject: where a subject is offered this semester, for advising a student: each
 * section's schedule, room, instructor and seats taken (students carrying it there against the section capacity).
 */
class SearchSubject extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Advising & Scheduling';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Search Subject';

    protected static ?string $title = 'Search subject';

    protected static ?string $slug = 'search-subject';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** Students carrying the subject in the class's section (their own section for it, else their enrollment's). */
    public static function taking(ClassSchedule $class): int
    {
        return EnrollmentSubject::query()
            ->where('subject_id', $class->subject_id)
            ->where(fn (Builder $q) => $q->whereNull('remark')->orWhereNotIn('remark', SubjectRemark::dropped()))
            ->whereHas('enrollment', fn (Builder $e) => $e->where('term_id', $class->term_id)->where('status', EnrollmentStatus::Enrolled))
            ->where(fn (Builder $q) => $q->where('section_id', $class->section_id)
                ->orWhere(fn (Builder $o) => $o->whereNull('section_id')->whereHas('enrollment', fn (Builder $e) => $e->where('section_id', $class->section_id))))
            ->count();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ClassSchedule::query()->with(['subject', 'section.gradeLevel', 'room', 'instructor', 'term']))
            ->defaultSort('subject_id')
            ->searchPlaceholder('Subject code or title')
            ->columns([
                TextColumn::make('subject.code')->label('Code')->weight('bold')->searchable()->sortable(),
                TextColumn::make('subject.name')->label('Subject')->searchable()->wrap(),
                TextColumn::make('units')->label('Lec/Lab units')
                    ->state(fn (ClassSchedule $record) => sprintf('%.1f/%.1f', $record->subject->lec_units, $record->subject->lab_units)),
                TextColumn::make('section.name')->label('Section')
                    ->description(fn (ClassSchedule $record) => $record->section->typeLabel()),
                TextColumn::make('schedule_text')->label('Schedule'),
                TextColumn::make('subject_term')->label('Term')->badge()->color('warning')->placeholder('-')->toggleable(),
                TextColumn::make('room.code')->label('Room')->placeholder('TBA'),
                TextColumn::make('instructor.full_name')->label('Instructor')->placeholder('TBA'),
                TextColumn::make('seats')->label('Students / capacity')
                    ->state(fn (ClassSchedule $record) => self::taking($record).' / '.$record->section->capacity)
                    ->color(fn (ClassSchedule $record) => self::taking($record) >= $record->section->capacity ? 'danger' : null),
                TextColumn::make('term.name')->label('School year / semester')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('school_year')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->default(fn () => SchoolYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $year) => $q->whereHas('term', fn (Builder $t) => $t->where('school_year_id', $year)))),
                SelectFilter::make('semester')->label('Semester')
                    ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
                    ->default(fn () => Term::current()?->type->value)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $type) => $q->whereHas('term', fn (Builder $t) => $t->where('type', $type)))),
                SelectFilter::make('grade_level')->label('Year level')
                    ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $id) => $q->whereHas('section', fn (Builder $s) => $s->where('grade_level_id', $id)))),
                SelectFilter::make('section_type')->label('Section type')
                    ->options(['block' => 'Block', 'non_block' => 'Non-block'])
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $type) => $q->whereHas('section', fn (Builder $s) => $s->where('is_block', $type === 'block')))),
            ])
            ->emptyStateHeading('No class offers a subject like that this semester');
    }
}
