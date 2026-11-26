<?php

namespace App\Modules\Registrar\Filament\Resources\Sections\RelationManagers;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ClassListRelationManager extends RelationManager
{
    protected static string $relationship = 'enrollments';

    protected static ?string $title = 'Class list';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'term'])
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->select('enrollments.*')
                ->orderByDesc('students.sex') // male first, as on DepEd class records
                ->orderBy('students.last_name')
                ->orderBy('students.first_name'))
            ->paginated(false)
            ->columns([
                TextColumn::make('row')->label('#')->rowIndex(),
                TextColumn::make('student.student_no')->label('Student no.'),
                TextColumn::make('student.full_name')->label('Name'),
                TextColumn::make('student.sex')->label('Sex'),
                TextColumn::make('term.type')->label('Term')->formatStateUsing(fn ($state) => $state->getLabel()),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->attribute('enrollments.status')
                    ->options(EnrollmentStatus::class)
                    ->default(EnrollmentStatus::Enrolled->value),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (Enrollment $record) => EnrollmentResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
