<?php

namespace App\Modules\Registrar\Filament\Resources\DocumentIssuances;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Filament\RegistrarMenu;
use App\Modules\Registrar\Filament\Resources\DocumentIssuances\Pages\ListDocumentIssuances;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Read-only log of released transcripts and certificates, with reprint. Listed under Registrar > Reports; it registers
 * the whole old-system Registrar menu (RegistrarMenu).
 */
class DocumentIssuanceResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = DocumentIssuance::class;

    protected static ?string $modelLabel = 'issued document';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Issued documents';

    public static function registerNavigationItems(): void
    {
        if (auth()->user()?->can('registrar.view')) {
            Filament::getCurrentOrDefaultPanel()->navigationItems(static::getNavigationItems());
        }
    }

    public static function getNavigationItems(): array
    {
        return RegistrarMenu::navigationItems();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'issuer']))
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('control_no')->label('Control no.')->searchable()->weight('bold')->copyable(),
                TextColumn::make('type')->badge()->color('gray'),
                TextColumn::make('student.student_no')->label('Student no.')->searchable(),
                TextColumn::make('student.last_name')
                    ->label('Student')
                    ->formatStateUsing(fn (DocumentIssuance $record) => $record->student->full_name)
                    ->url(fn (DocumentIssuance $record) => StudentResource::getUrl('view', ['record' => $record->student_id]))
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('purpose')->placeholder('-')->limit(40),
                TextColumn::make('issuer.name')->label('Issued by')->placeholder('-'),
                TextColumn::make('issued_at')->label('Issued')->dateTime('M j, Y g:i A')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(DocumentType::class),
                Filter::make('issued_between')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('issued_at', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('issued_at', '<=', $d))),
            ])
            ->recordActions([
                Action::make('reprint')
                    ->label('Reprint')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (DocumentIssuance $record) => route('documents.issuance', $record), shouldOpenInNewTab: true),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentIssuances::route('/'),
        ];
    }
}
