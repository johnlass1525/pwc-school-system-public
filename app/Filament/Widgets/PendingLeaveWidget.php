<?php

namespace App\Filament\Widgets;

use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Policies\LeaveRequestPolicy;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Leave waiting for approval, for users who approve leave. */
class PendingLeaveWidget extends TableWidget
{
    protected static ?int $sort = 11;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return LeaveRequestResource::canAccess() && LeaveRequestPolicy::canReviewApplications(auth()->user());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Leave waiting for approval')
            ->query(fn () => LeaveRequest::query()->with(['employee', 'leaveType'])->where('status', LeaveStatus::Pending)->orderBy('starts_on'))
            ->paginated(false)
            ->modifyQueryUsing(fn ($query) => $query->limit(5))
            ->recordUrl(fn () => LeaveRequestResource::getUrl('index'))
            ->columns([
                TextColumn::make('employee.full_name')->label('Employee')->weight('medium'),
                TextColumn::make('leaveType.name')->label('Type'),
                TextColumn::make('starts_on')->label('From')->date('M j'),
                TextColumn::make('ends_on')->label('To')->date('M j'),
                TextColumn::make('days')->numeric(1),
                TextColumn::make('created_at')->label('Filed')->since(),
            ])
            ->headerActions([
                Action::make('all')->label('Open leave requests')->link()->url(LeaveRequestResource::getUrl('index')),
            ])
            ->emptyStateHeading('No leave waiting for approval')
            ->emptyStateIcon('heroicon-o-check-circle');
    }
}
