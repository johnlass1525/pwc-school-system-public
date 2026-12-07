<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\HR\Filament\Resources\Employees\RelationManagers\PreviousEmploymentsRelationManager;

class PreviousEmploymentRecord extends EmployeeHistoryPage
{
    protected static ?string $title = 'Previous Employment Record';

    protected function records(): array
    {
        return [$this->recordsTable(PreviousEmploymentsRelationManager::class)];
    }
}
