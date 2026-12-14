<?php

namespace App\Modules\Students\Filament\Resources\Students;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Registrar\Filament\RelationManagers\StudentEnrollmentsRelationManager;
use App\Modules\Registrar\Filament\StudentPages\StudentChecklist;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Filament\Resources\Students\Pages\ViewStudent;
use App\Modules\Students\Filament\Resources\Students\RelationManagers\GuardiansRelationManager;
use App\Modules\Students\Filament\Resources\Students\Schemas\StudentForm;
use App\Modules\Students\Filament\Resources\Students\Schemas\StudentInfolist;
use App\Modules\Students\Filament\Resources\Students\Tables\StudentsTable;
use App\Modules\Students\Models\Student;
use App\Support\Filament\SidebarSection;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class StudentResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Student::class;

    protected static string|UnitEnum|null $navigationGroup = 'Admission';

    /** In the Admission menu's Student's Info Mgmt dropdown. */
    protected static ?string $navigationParentItem = "Student's Info Mgmt";

    protected static ?string $navigationLabel = 'View/Edit Information';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StudentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            GuardiansRelationManager::class,
            StudentEnrollmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudents::route('/'),
            'create' => CreateStudent::route('/create'),
            'view' => ViewStudent::route('/{record}'),
            'edit' => EditStudent::route('/{record}/edit'),
            'checklist' => StudentChecklist::route('/{record}/checklist'),
        ];
    }

    /**
     * Admission menu: "Registration" (new student, a menu item of its own) and "View/Edit Information" (the list, in the
     * Student's Info Mgmt dropdown).
     */
    public static function getNavigationItems(): array
    {
        $base = static::getRouteBaseName();
        $items = array_map(fn (NavigationItem $item) => $item
            ->isActiveWhen(fn () => request()->routeIs("{$base}.*") && ! request()->routeIs("{$base}.create")), parent::getNavigationItems());
        $items = [SidebarSection::parent(static::getNavigationParentItem()), ...$items];
        if (! auth()->user()?->can('create', Student::class)) {
            return $items;
        }

        return [
            NavigationItem::make('Registration')
                ->group(static::getNavigationGroup())
                ->icon(Heroicon::OutlinedUserPlus)
                ->sort(50)
                ->url(static::getUrl('create'))
                ->isActiveWhen(fn () => request()->routeIs("{$base}.create")),
            ...$items,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['student_no', 'lrn', 'last_name', 'first_name'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Student no.' => $record->student_no, 'Status' => $record->status->getLabel()];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
