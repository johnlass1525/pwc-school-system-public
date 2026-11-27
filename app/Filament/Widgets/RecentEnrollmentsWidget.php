<?php

namespace App\Filament\Widgets;

use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\Enrollment;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentEnrollmentsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return EnrollmentResource::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Latest enrollments')
            ->query(fn () => Enrollment::query()->with(['student', 'gradeLevel', 'program', 'section', 'term'])->latest('id'))
            ->paginated(false)
            ->defaultPaginationPageOption(5)
            ->modifyQueryUsing(fn ($query) => $query->limit(5))
            ->recordUrl(fn (Enrollment $record) => EnrollmentResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('student.student_no')->label('Student no.'),
                TextColumn::make('student.full_name')->label('Name')->weight('medium'),
                TextColumn::make('gradeLevel.name')->label('Level'),
                TextColumn::make('program.code')->label('Program')->placeholder('-'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('load_type')->label('Load')->badge()->placeholder('-'),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->label('When')->since(),
            ])
            ->headerActions([
                Action::make('all')->label('View all')->link()->url(EnrollmentResource::getUrl('index')),
            ])
            ->emptyStateHeading('No enrollments yet')
            ->emptyStateIcon('heroicon-o-clipboard-document-check');
    }
}
