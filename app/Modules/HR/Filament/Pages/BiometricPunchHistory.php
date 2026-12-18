<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SecurityMaintenancePerson;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BiometricPunchHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'biometric-punches';

    protected static ?string $title = 'Biometric Punch History';

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?string $navigationParentItem = 'Attendance';

    protected static bool $securityMaintenanceOnly = false;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('hr.attendance');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                abort_unless(static::canAccess(), 403);

                return BiometricPunch::query()
                    ->whereHas('enrollment', fn (Builder $query): Builder => static::$securityMaintenanceOnly
                        ? $query->whereNotNull('security_maintenance_id')
                        : $query->whereNull('security_maintenance_id'))
                    ->with(['enrollment.employee', 'enrollment.student', 'enrollment.securityMaintenance', 'zone']);
            })
            ->defaultSort('punched_at', 'desc')
            ->columns([
                TextColumn::make('punched_at')->label('Time recorded')->dateTime('M j, Y g:i:s A')->sortable(),
                TextColumn::make('person')->label('Name')
                    ->state(fn (BiometricPunch $record): ?string => $record->enrollment->person()?->full_name)
                    ->description(function (BiometricPunch $record): ?string {
                        $person = $record->enrollment->person();

                        return match (true) {
                            $person instanceof Employee => $person->employee_no,
                            $person instanceof SecurityMaintenancePerson => $person->personnel_no,
                            default => $person?->student_no,
                        };
                    }),
                TextColumn::make('person_type')->label('Type')
                    ->state(fn (BiometricPunch $record): string => match (true) {
                        $record->enrollment->security_maintenance_id !== null => 'Guard / Maintenance',
                        $record->enrollment->employee_id !== null => 'Employee',
                        default => 'Student assistant',
                    }),
                TextColumn::make('direction')->label('Punch')->badge()
                    ->formatStateUsing(fn (BiometricPunch $record): string => $record->directionLabel()),
                TextColumn::make('zone.name')->label('Zone')->placeholder('Unzoned'),
                TextColumn::make('zone_assignment')->label('Zone assignment')->badge()
                    ->state(fn (BiometricPunch $record): ?string => match ($record->zone_assignment_matched) {
                        true => 'Assigned zone', false => 'Outside assigned zone', null => null,
                    })->color(fn (string $state): string => $state === 'Assigned zone' ? 'success' : 'warning'),
                TextColumn::make('fingerprint_check')->label('Fingerprint')->badge()
                    ->state(fn (BiometricPunch $record): string => $record->fingerprint_bypassed ? 'Bypassed' : 'Verified')
                    ->color(fn (BiometricPunch $record): string => $record->fingerprint_bypassed ? 'warning' : 'success'),
            ])
            ->filters([
                Filter::make('work_date')->schema([DatePicker::make('date')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('work_date', $date))),
                SelectFilter::make('edtr_zone_id')->label('Zone')->relationship('zone', 'name')->searchable(),
                TernaryFilter::make('zone_assignment_matched')->label('Zone assignment')
                    ->trueLabel('Assigned zone')->falseLabel('Outside assigned zone'),
                SelectFilter::make('person_type')->label('Type')
                    ->options(['employee' => 'Employee', 'student-assistant' => 'Student assistant'])
                    ->visible(! static::$securityMaintenanceOnly)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $query, string $type) => $query->whereHas(
                            'enrollment',
                            fn (Builder $query): Builder => $query->whereNotNull(match ($type) {
                                'employee' => 'employee_id',
                                'security-maintenance' => 'security_maintenance_id',
                                default => 'student_id',
                            }),
                        ))),
            ]);
    }
}
