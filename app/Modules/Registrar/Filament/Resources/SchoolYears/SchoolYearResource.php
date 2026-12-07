<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Filament\Actions\GradingSetupAction;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\CreateSchoolYear;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\EditSchoolYear;
use App\Modules\Registrar\Filament\Resources\SchoolYears\Pages\ListSchoolYears;
use App\Modules\Registrar\Filament\Resources\SchoolYears\RelationManagers\TermsRelationManager;
use App\Modules\Registrar\Models\SchoolYear;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Term;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;
use App\Support\Filament\InSidebarSection;

class SchoolYearResource extends Resource
{
    use InSidebarSection;
    use ChecksPageAccess;

    protected static ?string $model = SchoolYear::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    /** In the Registrar setup dropdown of the Registrar menu (SidebarSection). */
    protected static ?string $navigationParentItem = 'Registrar setup';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->placeholder('2026-2027')
                    ->regex('/^\d{4}-\d{4}$/')
                    ->unique(ignoreRecord: true),
                DatePicker::make('starts_on')->required(),
                DatePicker::make('ends_on')->required()->after('starts_on'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold'),
                TextColumn::make('starts_on')->date(),
                TextColumn::make('ends_on')->date(),
                IconColumn::make('is_current')->label('Current')->boolean(),
                TextColumn::make('current_semester')->label('Current semester')
                    ->state(fn (SchoolYear $record) => $record->is_current ? Term::current()?->type->getLabel() : null)
                    ->badge()->placeholder('-'),
                TextColumn::make('terms_count')->counts('terms')->label('Terms'),
            ])
            ->recordActions([
                // The default school year and semester of every dropdown, set together.
                Action::make('makeCurrent')
                    ->label(fn (SchoolYear $record) => $record->is_current ? 'Change current semester' : 'Set as current')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->authorize(fn (SchoolYear $record) => auth()->user()->can('update', $record))
                    ->modalHeading(fn (SchoolYear $record) => "Current school year and semester: {$record->name}")
                    ->modalDescription('Every school year and semester dropdown starts on these. Pre-Nursery to Grade 10 and Senior High start on this school year\'s Full year.')
                    ->schema([
                        Select::make('term_id')
                            ->label('Current semester')
                            ->options(fn (SchoolYear $record) => $record->terms()->where('type', '!=', TermType::FullYear)->get()
                                ->sortBy(fn (Term $t) => array_search($t->type, TermType::cases(), true))
                                ->mapWithKeys(fn (Term $t) => [$t->id => $t->type->getLabel()])->all())
                            ->default(fn (SchoolYear $record) => ($record->is_current ? Term::current()?->id : null)
                                ?? $record->terms()->where('type', TermType::FirstSemester)->value('id'))
                            ->required(fn (SchoolYear $record) => $record->terms()->where('type', '!=', TermType::FullYear)->exists()),
                    ])
                    ->action(function (SchoolYear $record, array $data) {
                        $record->makeCurrent(filled($data['term_id'] ?? null) ? Term::query()->find($data['term_id']) : null);
                        Notification::make()->success()->title("Current: {$record->name}".(($t = Term::current()) ? " {$t->type->getLabel()}" : ''))->send();
                    }),
                GradingSetupAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TermsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSchoolYears::route('/'),
            'create' => CreateSchoolYear::route('/create'),
            'edit' => EditSchoolYear::route('/{record}/edit'),
        ];
    }
}
