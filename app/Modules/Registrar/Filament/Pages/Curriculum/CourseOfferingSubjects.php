<?php

namespace App\Modules\Registrar\Filament\Pages\Curriculum;

use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\Subject;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Curriculum > List of Course Offering Subject (old system's page): search a subject, then every curriculum that
 * offers it (course / strand or department, curriculum year, year level and semester), open or closed.
 */
class CourseOfferingSubjects extends CurriculumPage implements HasTable
{
    use InteractsWithTable;

    protected static ?int $navigationSort = 60;

    protected static ?string $navigationLabel = 'List of Course Offering Subject';

    protected static ?string $title = 'List of Course Offering Subject';

    protected static ?string $slug = 'curriculum/course-offering-subject';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Select::make('subject_id')->label('Subject')
                    ->placeholder('Search by subject code or title')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Subject::query()
                        ->where(fn (Builder $q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                        ->orderBy('code')->limit(50)->get()
                        ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]))
                    ->getOptionLabelUsing(fn ($value) => ($s = Subject::withTrashed()->find($value)) ? "{$s->code} - {$s->name}" : null)
                    ->afterStateUpdated(fn () => $this->resetTable()),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Group::make([EmbeddedTable::make()])->visible(fn () => filled($this->data['subject_id'] ?? null)),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => CurriculumSubject::query()
                ->where('subject_id', $this->data['subject_id'] ?? 0)
                ->whereNotNull('curriculum_id')
                ->whereHas('curriculum')
                ->with(['curriculum.program', 'gradeLevel']))
            ->heading('Courses offering the subject')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(15)
            ->emptyStateHeading('No curriculum offers this subject')
            ->columns([
                TextColumn::make('curriculum.program_title')->label('Course / Strand')->wrap()
                    ->state(fn (CurriculumSubject $row) => $row->curriculum->program
                        ? trim("{$row->curriculum->program->code} - {$row->curriculum->program->name}".($row->curriculum->major ? " ({$row->curriculum->major})" : ''))
                        : $row->curriculum->department?->getLabel()),
                TextColumn::make('curriculum.code')->label('Curriculum'),
                TextColumn::make('curriculum.effective_school_year')->label('Curriculum year'),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('term_type')->label('Semester')->placeholder('-')
                    ->formatStateUsing(fn ($state) => $state?->getLabel()),
                TextColumn::make('curriculum.is_active')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Open' : 'Closed')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('open')->label('Curriculum status')->trueLabel('Open to new students')->falseLabel('Closed')
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('curriculum', fn ($c) => $c->where('is_active', true)),
                        false: fn (Builder $q) => $q->whereHas('curriculum', fn ($c) => $c->where('is_active', false)),
                    ),
            ]);
    }
}
