<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\SecurityMaintenanceResource;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use App\Modules\HR\Services\EmployeeDocumentService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Computed;

class SecurityMaintenanceFiles extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = SecurityMaintenanceResource::GROUP;

    protected static ?string $title = '201 File';

    protected static ?int $navigationSort = 20;

    public int|string|null $personnelId = null;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && SecurityMaintenanceResource::canViewAny()
            && (bool) auth()->user()?->can('hr.manage');
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    #[Computed]
    public function person(): ?SecurityMaintenancePerson
    {
        return SecurityMaintenanceResource::getRecordRouteBindingEloquentQuery()->find($this->personnelId);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                SecurityMaintenanceResource::personnelPicker('personnelId')
                    ->afterStateUpdated(function (): void {
                        unset($this->person);
                    }),
            ])->footerActions([
                Action::make('print201')->label('Print 201 File')
                    ->visible(fn (): bool => $this->person !== null)
                    ->url(fn (): ?string => $this->person ? route('documents.security-maintenance-201', $this->person) : null)
                    ->openUrlInNewTab(),
            ]),
            View::make('hr::documents.security-maintenance-201')->visible(fn (): bool => $this->person !== null)
                ->viewData(fn (): array => $this->person
                    ? ['person' => $this->person, 'photo' => app(EmployeeDocumentService::class)->profilePhoto($this->person->photo_path)] : []),
        ]);
    }
}
