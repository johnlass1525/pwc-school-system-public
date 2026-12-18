<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Admission > Search > Students: find a student by number or name, with their course, year level and last enrollment. */
class SearchStudents extends AdmissionDropdownPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationParentItem = 'Search';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Students';

    protected static ?string $title = 'Search students';

    protected static ?string $slug = 'admission/search/students';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return self::studentColumns($table)
            ->query(Student::query()->with(['program', 'gradeLevel', 'enrollments' => fn ($q) => $q->with('term')->latest('term_id')->limit(1)]))
            ->heading('Students')
            ->searchPlaceholder('Student no. or name')
            ->filters([
                SelectFilter::make('status')->options(StudentStatus::class),
                SelectFilter::make('program_id')->label('Course / strand')->searchable()
                    ->options(fn () => Program::query()->orderBy('code')->get()->mapWithKeys(fn (Program $p) => [$p->id => trim("{$p->code} {$p->major}")])->all()),
                SelectFilter::make('grade_level_id')->label('Year level')
                    ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
            ]);
    }

    /** Student no., name, course, year level, status and a View link, shared by the Search pages. */
    public static function studentColumns(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                TextColumn::make('student_no')->label('Student no.')->searchable(['student_no', 'temporary_no'])->sortable()
                    ->description(fn (Student $record) => $record->is_temporary ? 'Temporary ID' : null),
                TextColumn::make('full_name')->label('Name')->searchable(['last_name', 'first_name', 'middle_name'])
                    ->sortable(['last_name', 'first_name']),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('status')->badge(),
                TextColumn::make('last_enrolled')->label('Last enrolled')->placeholder('Never')
                    ->state(fn (Student $record) => $record->enrollments->first()?->term?->name),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon('heroicon-o-eye')->link()
                    ->visible(fn () => StudentResource::canViewAny())
                    ->url(fn (Student $record) => StudentResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
