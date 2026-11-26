<?php

namespace App\Modules\Registrar\Filament\RelationManagers;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Enrollment history shown on the student profile (Students module). */
class StudentEnrollmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Enrollment history';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('registrar.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['term', 'gradeLevel', 'program', 'section']))
            ->defaultSort('id', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('term.name')->label('Term'),
                TextColumn::make('gradeLevel.name')->label('Grade level'),
                TextColumn::make('program.code')->label('Program')->placeholder('-'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('status')->badge(),
            ])
            ->headerActions([
                Action::make('enroll')
                    ->label('Enroll')
                    ->icon(Heroicon::OutlinedPlus)
                    ->visible(fn () => auth()->user()->can('create', Enrollment::class))
                    ->url(fn () => EnrollmentResource::getUrl('create', ['student' => $this->getOwnerRecord()->getKey()])),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (Enrollment $record) => EnrollmentResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
