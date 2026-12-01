<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PicksStudentEnrollment;
use App\Modules\Registrar\Models\LoadOverride;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Override student load: raise (or lower) the maximum units a student may carry this term, with the
 * approval number, approver and date. Add subjects refuses anything over the maximum.
 */
class OverrideStudentLoad extends Page implements HasTable
{
    use InteractsWithTable;
    use PicksStudentEnrollment;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?int $navigationSort = 13;

    protected static ?string $navigationLabel = 'Override student load';

    protected static ?string $title = 'Override student load';

    protected static ?string $slug = 'override-student-load';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.enroll');
    }

    public function mount(): void
    {
        $this->form->fill([...$this->pickerDefaults(), 'approved_by' => null, 'approval_no' => null, 'new_max' => null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),

            Section::make('Student')
                ->columnSpanFull()
                ->visible(fn () => $this->enrollment() !== null)
                ->schema(fn () => $this->studentEntries()),

            Section::make('Overload')
                ->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->visible(fn () => $this->enrollment() !== null)
                ->description(fn () => ($e = $this->enrollment()) ? sprintf(
                    'Total maximum units allowed in this term: %s (curriculum: %s).',
                    ($m = app(ChangeOfSubjectsService::class)->maxUnits($e)) !== null ? number_format($m, 1) : 'no limit',
                    ($c = app(ChangeOfSubjectsService::class)->curriculumMaxUnits($e)) !== null ? number_format($c, 1) : 'none',
                ) : null)
                ->schema([
                    TextInput::make('new_max')
                        ->label('New total maximum units allowed in this term')
                        ->numeric()->step(0.5)->minValue(0.5)->maxValue(60)
                        ->required()
                        ->columnSpanFull(),
                    TextInput::make('approval_no')->label('Approval no.')->maxLength(50),
                    TextInput::make('approved_by')->label('Approved by')->required()->maxLength(255)->placeholder('e.g. Dean, College of IT'),
                    DatePicker::make('approved_on')->label('Approval date')->required()->default(today())->maxDate(today()),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('overload')
                ->footer([
                    Actions::make([
                        Action::make('overload')->label('Overload')->icon(Heroicon::OutlinedArrowTrendingUp)->submit('overload')
                            ->visible(fn () => $this->enrollment() !== null),
                        Action::make('reset')->label('Back to curriculum maximum')->color('gray')
                            ->visible(fn () => $this->enrollment()?->max_units !== null)
                            ->requiresConfirmation()
                            ->schema([
                                TextInput::make('approved_by')->label('Approved by')->required()->maxLength(255),
                                TextInput::make('approval_no')->label('Approval no.')->maxLength(50),
                            ])
                            ->action(fn (array $data, Action $action) => $this->save(null, $data['approval_no'] ?? null, $data['approved_by'], today()->toDateString(), $action)),
                        Action::make('goToAdd')->label('Go to add subjects')->link()->icon(Heroicon::OutlinedPlusCircle)
                            ->visible(fn () => $this->enrollment() !== null && AddSubjects::canAccess())
                            ->url(fn () => AddSubjects::getUrl(['enrollment' => $this->data['enrollment_id']])),
                    ]),
                ]),
            EmbeddedTable::make()->visible(fn () => $this->enrollment() !== null),
        ]);
    }

    public function overload(): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $this->save($data['new_max'], $data['approval_no'] ?? null, $data['approved_by'], $data['approved_on']);
    }

    private function save(mixed $newMax, ?string $approvalNo, string $approvedBy, string $approvedOn, ?Action $action = null): void
    {
        $enrollment = $this->enrollment();
        abort_unless($enrollment !== null, 404);

        try {
            $enrollment = app(ChangeOfSubjectsService::class)->overrideMaxUnits($enrollment, $newMax, $approvalNo, $approvedBy, $approvedOn);
        } catch (ValidationException $e) {
            if ($action) {
                Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                $action->halt();
            }
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all());
        }

        $this->forget();
        $this->data['new_max'] = null;
        $this->data['approval_no'] = null;
        Notification::make()->success()->title($newMax !== null
            ? sprintf('Maximum set to %.1f units for %s', $enrollment->max_units, $enrollment->term->name)
            : 'Back to the curriculum maximum')->send();
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Overload history')
            ->query(fn () => LoadOverride::query()->with('changer')->where('enrollment_id', $this->data['enrollment_id'] ?? 0)->latest('id'))
            ->paginated(false)
            ->columns([
                TextColumn::make('approved_on')->label('Approval date')->date('M j, Y'),
                TextColumn::make('previous_max')->label('From')->numeric(1)->placeholder('-'),
                TextColumn::make('new_max')->label('To')->numeric(1)->placeholder('Curriculum maximum')->weight('bold'),
                TextColumn::make('approval_no')->label('Approval no.')->placeholder('-'),
                TextColumn::make('approved_by')->label('Approved by'),
                TextColumn::make('changer.name')->label('Entered by')->placeholder('-'),
                TextColumn::make('created_at')->label('Entered')->dateTime('M j, Y g:i A'),
            ])
            ->emptyStateHeading('No overload yet');
    }
}
