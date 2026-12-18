<?php

namespace App\Modules\Students\Filament\Resources\Students\Tables;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                ImageColumn::make('photo_path')
                    ->label('')
                    ->disk('public')
                    ->circular()
                    ->imageSize(32),
                TextColumn::make('student_no')
                    ->label('Student no.')
                    ->searchable(['student_no', 'temporary_no'])
                    ->sortable()
                    ->description(fn ($record) => $record->is_temporary ? 'Temporary ID' : null),
                TextColumn::make('last_name')
                    ->label('Name')
                    ->formatStateUsing(fn ($record) => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'middle_name'])
                    ->sortable(['last_name', 'first_name']),
                TextColumn::make('lrn')
                    ->label('LRN')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sex'),
                TextColumn::make('birthdate')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('contact_no')
                    ->label('Contact no.')
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Registered')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(StudentStatus::class)
                    ->multiple(),
                SelectFilter::make('sex')
                    ->options(Sex::class),
                // Grade level comes from the student's enrollment in the current school year.
                SelectFilter::make('grade_level')
                    ->label('Grade level (current school year)')
                    ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $levelId) => $q->whereHas('enrollments', fn (Builder $e) => $e
                            ->where('grade_level_id', $levelId)
                            ->where('status', EnrollmentStatus::Enrolled)
                            ->whereHas('term.schoolYear', fn (Builder $y) => $y->where('is_current', true))))),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
