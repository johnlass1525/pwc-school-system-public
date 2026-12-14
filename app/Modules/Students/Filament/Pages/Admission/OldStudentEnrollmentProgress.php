<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Accounting\Enums\PaymentStatus;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admission > Search > OLD Stud Enrollment Progress: old students (enrolled in an earlier semester, still active) and
 * how far each is in enrolling for the chosen semester: not yet enrolled, enrolled, assessed, or with payment.
 */
class OldStudentEnrollmentProgress extends AdmissionDropdownPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationParentItem = 'Search';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'OLD Stud Enrollment Progress';

    protected static ?string $title = 'Old Student Enrollment Progress';

    protected static ?string $slug = 'admission/search/old-student-progress';

    /** @var array<string, string> */
    public const PROGRESS = ['not_enrolled' => 'Not yet enrolled', 'enrolled' => 'Enrolled, not assessed', 'assessed' => 'Assessed, no payment', 'paid' => 'With payment'];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['term_id' => Term::current()?->id]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('term_id')->label('School year / semester')->selectablePlaceholder(false)->live()
                ->options(fn () => Term::query()->orderByDesc('id')->get()->mapWithKeys(fn (Term $t) => [$t->id => $t->name])->all())
                ->afterStateUpdated(fn () => $this->resetTable()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form'), EmbeddedTable::make()]);
    }

    private function termId(): int
    {
        return (int) ($this->data['term_id'] ?? 0);
    }

    /** Enrollments of the student in the chosen semester. */
    private function inTerm(): \Closure
    {
        $termId = $this->termId();

        return fn ($q) => $q->where('term_id', $termId);
    }

    public function table(Table $table): Table
    {
        $termId = $this->termId();
        $paid = fn () => PaymentLine::query()->select('enrollment_id')->whereNotNull('enrollment_id')
            ->whereHas('payment', fn ($p) => $p->where('status', PaymentStatus::Valid));

        return SearchStudents::studentColumns($table)
            ->query(Student::query()->with(['program', 'gradeLevel', 'enrollments' => fn ($q) => $q->with(['term', 'assessment'])->latest('term_id')])
                ->where('status', StudentStatus::Active)
                ->whereHas('enrollments', fn ($q) => $q->where('term_id', '<', $termId)))
            ->heading('Old students')
            ->description('Enrolled in an earlier semester and still active.')
            ->pushColumns([
                TextColumn::make('progress')->label('Progress this semester')->badge()
                    ->state(function (Student $record) use ($termId) {
                        $e = $record->enrollments->firstWhere('term_id', $termId);

                        return match (true) {
                            ! $e => self::PROGRESS['not_enrolled'],
                            PaymentLine::query()->where('enrollment_id', $e->id)->whereHas('payment', fn ($p) => $p->where('status', PaymentStatus::Valid))->exists() => self::PROGRESS['paid'],
                            $e->assessment !== null => self::PROGRESS['assessed'],
                            default => self::PROGRESS['enrolled'],
                        };
                    })
                    ->color(fn (string $state) => match ($state) {
                        self::PROGRESS['not_enrolled'] => 'gray',
                        self::PROGRESS['paid'] => 'success',
                        default => 'warning',
                    }),
            ])
            ->filters([
                SelectFilter::make('progress')->label('Progress')->options(self::PROGRESS)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'not_enrolled' => $query->whereDoesntHave('enrollments', $this->inTerm()),
                        'enrolled' => $query->whereHas('enrollments', fn ($q) => $q->where('term_id', $termId)->whereDoesntHave('assessment')->whereNotIn('id', $paid())),
                        'assessed' => $query->whereHas('enrollments', fn ($q) => $q->where('term_id', $termId)->whereHas('assessment')->whereNotIn('id', $paid())),
                        'paid' => $query->whereHas('enrollments', fn ($q) => $q->where('term_id', $termId)->whereIn('id', $paid())),
                        default => $query,
                    }),
            ]);
    }
}
