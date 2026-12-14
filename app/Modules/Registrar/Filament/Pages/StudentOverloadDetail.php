<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\LoadOverride;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class StudentOverloadDetail extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Student Overload Detail';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => LoadOverride::query()->whereHas('enrollment')
            ->with(['enrollment.student', 'enrollment.program', 'enrollment.gradeLevel', 'enrollment.term.schoolYear', 'changer']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('enrollment.student.full_name')->label('Student')->searchable(['last_name', 'first_name']),
                TextColumn::make('enrollment.program.code')->label('Course')->placeholder('—'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year level'),
                TextColumn::make('enrollment.term.name')->label('School year / semester'),
                TextColumn::make('previous_max')->label('Previous limit')->numeric(1)->placeholder('No limit'),
                TextColumn::make('new_max')->label('Approved limit')->numeric(1)->placeholder('Curriculum maximum'),
                TextColumn::make('approval_no')->label('Approval no.')->searchable()->placeholder('—'),
                TextColumn::make('approved_by')->label('Approved by')->searchable(),
                TextColumn::make('approved_on')->label('Approval date')->date()->sortable(),
                TextColumn::make('changer.name')->label('Entered by')->placeholder('—'),
            ])
            ->filters([YearSemesterPicker::schoolYearFilter('enrollment.term'), YearSemesterPicker::semesterFilter('enrollment.term')])
            ->recordActions([
                Action::make('studentLoad')->label('Open Student Load')
                    ->visible(fn (): bool => OverrideStudentLoad::canAccess())
                    ->url(fn (LoadOverride $record): string => OverrideStudentLoad::getUrl(['enrollment' => $record->enrollment_id])),
            ])
            ->emptyStateHeading('No load approvals match these filters');
    }
}
