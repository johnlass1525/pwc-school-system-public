<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\BiometricPunch;
use App\Modules\HR\Models\Employee;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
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

                return BiometricPunch::query()->with(['enrollment.employee', 'enrollment.student']);
            })
            ->defaultSort('punched_at', 'desc')
            ->columns([
                TextColumn::make('punched_at')->label('Time recorded')->dateTime('M j, Y g:i:s A')->sortable(),
                TextColumn::make('person')->label('Name')
                    ->state(fn (BiometricPunch $record): ?string => $record->enrollment->person()?->full_name)
                    ->description(function (BiometricPunch $record): ?string {
                        $person = $record->enrollment->person();

                        return $person instanceof Employee ? $person->employee_no : $person?->student_no;
                    }),
                TextColumn::make('person_type')->label('Type')
                    ->state(fn (BiometricPunch $record): string => $record->enrollment->employee_id === null ? 'Student assistant' : 'Employee'),
                TextColumn::make('direction')->label('Punch')->badge()
                    ->formatStateUsing(fn (BiometricPunch $record): string => $record->directionLabel()),
                TextColumn::make('fingerprint_check')->label('Fingerprint')->badge()
                    ->state(fn (BiometricPunch $record): string => $record->fingerprint_bypassed ? 'Bypassed' : 'Verified')
                    ->color(fn (BiometricPunch $record): string => $record->fingerprint_bypassed ? 'warning' : 'success'),
            ])
            ->filters([
                Filter::make('work_date')->schema([DatePicker::make('date')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('work_date', $date))),
                SelectFilter::make('person_type')->label('Type')
                    ->options(['employee' => 'Employee', 'student-assistant' => 'Student assistant'])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['value'] ?? null, fn (Builder $query, string $type) => $query->whereHas(
                            'enrollment',
                            fn (Builder $query): Builder => $query->whereNotNull($type === 'employee' ? 'employee_id' : 'student_id'),
                        ))),
            ]);
    }
}
