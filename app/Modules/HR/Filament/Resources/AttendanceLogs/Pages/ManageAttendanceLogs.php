<?php

namespace App\Modules\HR\Filament\Resources\AttendanceLogs\Pages;

use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Services\AttendanceService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ManageAttendanceLogs extends ManageRecords
{
    protected static string $resource = AttendanceLogResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Import time clock file')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(fn () => auth()->user()->can('create', AttendanceLog::class))
                ->modalDescription('CSV or Excel export from the biometric device, with a header row. Needs an ID column (Biometric ID, Employee No, AC-No or User ID) and a Date/Time column (or separate Date and Time). First punch of the day = time in, last = time out. Days edited by hand are not overwritten.')
                ->schema([
                    FileUpload::make('file')
                        ->required()
                        ->disk('local')
                        ->directory('attendance-imports')
                        ->preserveFilenames(false)
                        ->acceptedFileTypes([
                            'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->maxSize(10240),
                ])
                ->action(function (array $data, Action $action) {
                    $path = Storage::disk('local')->path($data['file']);

                    try {
                        $r = app(AttendanceService::class)->import($path);
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Import failed')->body(collect($e->errors())->flatten()->first())->persistent()->send();
                        $action->halt();
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }

                    $body = "{$r['punches']} punches → {$r['days']} employee-days updated.";
                    if ($r['skipped_manual']) {
                        $body .= " {$r['skipped_manual']} manually edited day(s) kept.";
                    }
                    if ($r['invalid_rows']) {
                        $body .= " {$r['invalid_rows']} row(s) without a valid ID or date skipped.";
                    }
                    if ($r['unknown_ids']) {
                        $body .= ' Unknown IDs (set Time clock ID on the employee): '.implode(', ', array_slice($r['unknown_ids'], 0, 15)).(count($r['unknown_ids']) > 15 ? ' …' : '');
                    }

                    Notification::make()->title('Attendance imported')->body($body)
                        ->{$r['unknown_ids'] ? 'warning' : 'success'}()->persistent()->send();
                }),

            CreateAction::make()
                ->label('Add manually')
                ->using(fn (array $data) => AttendanceLogResource::saveManual($data)),
        ];
    }
}
