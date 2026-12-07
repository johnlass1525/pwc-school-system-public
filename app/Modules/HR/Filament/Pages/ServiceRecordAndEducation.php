<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\EducationRecordsRelationManager;
use App\Modules\HR\Filament\Resources\Employees\RelationManagers\ServiceRecordsRelationManager;
use App\Modules\HR\Models\EmploymentContract;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Livewire\Attributes\Locked;

class ServiceRecordAndEducation extends EmployeeHistoryPage
{
    protected static ?string $title = 'Service Record and Education';

    #[Locked]
    public ?string $screen = null;

    public static function canAccessScreen(string $screen): bool
    {
        return parent::canAccess() && PageAccess::allowsPage($screen === 'education' ? 'hr.education' : 'hr.service_record');
    }

    public function mount(): void
    {
        $screen = request()->query('screen');
        abort_unless(in_array($screen, [null, 'service-record', 'education'], true), 404);
        $this->screen = $screen;
        $this->hydrate();
    }

    public function hydrate(): void
    {
        abort_unless($this->screen === null ? self::canAccess() : self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return match ($this->screen) {
            'service-record' => 'Service Record',
            'education' => 'Education',
            default => static::$title,
        };
    }

    protected function records(): array
    {
        if ($this->screen === 'education' || ! self::canAccessScreen('service-record')) {
            return [$this->recordsTable(EducationRecordsRelationManager::class)];
        }

        return [
            $this->recordsTable(ServiceRecordsRelationManager::class),
            ...($this->screen === null && self::canAccessScreen('education') ? [$this->recordsTable(EducationRecordsRelationManager::class)] : []),
            Section::make('School contract history')->collapsible()->collapsed()->schema([
                RepeatableEntry::make('contracts')->hiddenLabel()->placeholder('No school contracts on file.')
                    ->state(fn (): array => $this->employee->contracts()->with('position')->latest('starts_on')->get()
                        ->map(fn (EmploymentContract $contract): array => [
                            'position' => $contract->position?->title,
                            'tenure' => $contract->employment_status->getLabel(),
                            'from' => $contract->starts_on->format('M j, Y'),
                            'to' => $contract->ends_on?->format('M j, Y') ?? 'Open-ended',
                        ])->all())
                    ->table([TableColumn::make('Position'), TableColumn::make('Tenure'), TableColumn::make('From'), TableColumn::make('To')])
                    ->schema([TextEntry::make('position')->placeholder('-'), TextEntry::make('tenure'), TextEntry::make('from'), TextEntry::make('to')]),
            ]),
        ];
    }
}
