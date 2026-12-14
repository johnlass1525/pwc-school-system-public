<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\Action;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Admission > Search > Temporary Students: students registered (on Registration) but not enrolled in any semester yet,
 * newest first, with a link to enroll them.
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
            ->query(Student::query()->with(['program', 'gradeLevel', 'enrollments'])->whereDoesntHave('enrollments'))
            ->heading('Registered, not yet enrolled')
            ->description('Students with a record but no enrollment in any semester yet.')
            ->defaultSort('created_at', 'desc')
            ->pushColumns([
                TextColumn::make('entry_status')->label('Entry')->badge()->color('gray'),
                TextColumn::make('created_at')->label('Registered')->date('M j, Y')->sortable(),
            ])
            ->pushRecordActions([
                Action::make('enroll')->label('Enroll')->icon('heroicon-o-user-plus')->link()
                    ->visible(fn () => EnrollmentResource::canCreate())
                    ->url(fn (Student $record) => EnrollmentResource::getUrl('create', ['student' => $record->id])),
            ])
            ->filters([
                SelectFilter::make('entry_status')->label('Entry')->options(EntryStatus::class),
            ]);
    }
}
