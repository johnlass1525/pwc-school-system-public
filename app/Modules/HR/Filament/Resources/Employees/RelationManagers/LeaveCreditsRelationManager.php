<?php

namespace App\Modules\HR\Filament\Resources\Employees\RelationManagers;

use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Per-employee credit adjustments (prorated for new hires, carried over, etc.).
 * Without an adjustment, the leave type's annual credits apply.
 */
class LeaveCreditsRelationManager extends RelationManager
{
    protected static string $relationship = 'leaveCredits';

    protected static ?string $title = 'Leave credit adjustments';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('hr.manage');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('leave_type_id')->label('Leave type')->required()
                ->options(fn () => LeaveType::query()->availableTo($this->getOwnerRecord())->whereNotNull('annual_credits')->orderBy('code')->pluck('name', 'id')),
            TextInput::make('year')->label('Leave start year')->integer()->required()
                ->default(fn (): int => LeaveInterval::yearFor(today()))->minValue(2000)->maxValue(2100)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                    ->where('employee_id', $this->getOwnerRecord()->id)
                    ->where('leave_type_id', $get('leave_type_id'))),
            TextInput::make('credits')->label('Credits for the year')->numeric()->minValue(0)->maxValue(365)->required(),
            TextInput::make('remarks')->maxLength(255)->placeholder('e.g. Prorated for hire in August'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Replaces the leave type\'s yearly credits for this employee. Without an adjustment, the default applies.')
            ->modifyQueryUsing(fn ($query) => $query->with('leaveType'))
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('year')->label('Leave interval')->formatStateUsing(fn (int $state): string => LeaveInterval::label($state)),
                TextColumn::make('leaveType.name')->label('Leave type'),
                TextColumn::make('credits')->numeric(2),
                TextColumn::make('remarks')->placeholder('-'),
            ])
            ->headerActions([CreateAction::make()->label('Adjust credits')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
