<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Reports > Search Student: find a student by ID, LRN or name and see where they are enrolled. */
class SearchStudent extends EnrollmentReport
{
    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Search Student';

    protected static ?string $title = 'Search student';

    protected static ?string $slug = 'reports/search-student';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Student::query()->with(['gradeLevel', 'program']))
            ->defaultSort('last_name')
            ->searchPlaceholder('Student ID, LRN or name')
            ->columns([
                TextColumn::make('student_no')->label('Student ID')->searchable()->sortable(),
                TextColumn::make('lrn')->label('LRN')->searchable()->placeholder('-')->toggleable(),
                TextColumn::make('last_name')->label('Name')->formatStateUsing(fn ($state, Student $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'middle_name'])->sortable(),
                TextColumn::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                TextColumn::make('program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('latest')->label('Latest enrollment')
                    ->state(function (Student $record) {
                        $e = $record->enrollments()->with(['term', 'section'])->latest('term_id')->first();

                        return $e ? $e->term->name.($e->section ? " · {$e->section->name}" : '')." · {$e->status->getLabel()}" : null;
                    })
                    ->placeholder('Never enrolled'),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->options(StudentStatus::class),
                static::levelFilter(),
                static::programFilter(),
            ])
            ->recordUrl(fn (Student $record) => StudentResource::getUrl('view', ['record' => $record]));
    }
}
