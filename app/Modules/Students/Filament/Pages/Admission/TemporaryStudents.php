<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Admission > Search > Temporary Students: students registered on Registration who still have a temporary ID (not yet
 * enrolled), newest first. Enroll (after the downpayment) issues the official student number; Delete archives one who
 * did not pursue enrolling (refused while an official receipt of theirs is valid).
 */
class TemporaryStudents extends AdmissionDropdownPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationParentItem = 'Search';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Temporary Students';

    protected static ?string $title = 'Temporary Students';

    protected static ?string $slug = 'admission/search/temporary-students';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return SearchStudents::studentColumns($table)
            ->query(Student::query()->with(['program', 'gradeLevel', 'enrollments'])->where('is_temporary', true))
            ->heading('Registered, not yet enrolled (temporary ID)')
            ->description('Registered students are not official yet: after the downpayment, enrolling them issues the official student number. Delete those who did not pursue enrolling.')
            ->defaultSort('created_at', 'desc')
            ->pushColumns([
                TextColumn::make('entry_status')->label('Entry')->badge()->color('gray'),
                TextColumn::make('created_at')->label('Registered')->date('M j, Y')->sortable(),
            ])
            ->pushRecordActions([
                Action::make('enroll')->label('Enroll')->icon('heroicon-o-user-plus')->link()
                    ->visible(fn () => EnrollmentResource::canCreate())
                    ->url(fn (Student $record) => EnrollmentResource::getUrl('create', ['student' => $record->id])),
                Action::make('deleteTemporary')->label('Delete')->icon('heroicon-o-trash')->color('danger')->link()
                    ->visible(fn (Student $record) => auth()->user()?->can('delete', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalHeading(fn (Student $record) => "Delete temporary student {$record->student_no}?")
                    ->modalDescription(fn (Student $record) => "{$record->full_name} did not pursue enrolling. The record is archived and the temporary ID is not reused.")
                    ->action(function (Student $record) {
                        app(StudentService::class)->deleteTemporary($record);
                        Notification::make()->success()->title("Temporary student {$record->student_no} deleted")->send();
                    }),
            ])
            ->filters([
                SelectFilter::make('entry_status')->label('Entry')->options(EntryStatus::class),
            ]);
    }
}
