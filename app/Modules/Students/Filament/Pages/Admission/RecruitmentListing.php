<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Students\Models\StudentRecruitment;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Admission > Search > Recruitment Listing: the students' recruitment info (Recruitment Info), by source and recruiter. */
class RecruitmentListing extends AdmissionDropdownPage implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationParentItem = 'Search';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Recruitment Listing';

    protected static ?string $title = 'Recruitment Listing';

    protected static ?string $slug = 'admission/search/recruitment';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(StudentRecruitment::query()->with(['student.program', 'student.gradeLevel']))
            ->heading('Recruited students')
            ->defaultSort('recruited_on', 'desc')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->emptyStateHeading('No recruitment info yet')
            ->emptyStateDescription('Encode it on Student\'s Info Mgmt > Recruitment Info.')
            ->columns([
                TextColumn::make('student.student_no')->label('Student no.')->searchable(),
                TextColumn::make('student.full_name')->label('Name')->searchable(['last_name', 'first_name']),
                TextColumn::make('student.program.code')->label('Course / strand')->placeholder('-'),
                TextColumn::make('source')->badge()->color('gray')->formatStateUsing(fn (string $state) => StudentRecruitment::SOURCES[$state] ?? $state),
                TextColumn::make('recruited_by')->label('Recruiter')->placeholder('-')->searchable()
                    ->description(fn (StudentRecruitment $r) => StudentRecruitment::RECRUITER_TYPES[$r->recruiter_type] ?? null),
                TextColumn::make('recruited_on')->label('Date')->date('M j, Y')->sortable()->placeholder('-'),
                TextColumn::make('remarks')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('source')->options(StudentRecruitment::SOURCES),
                SelectFilter::make('recruiter_type')->label('Recruiter type')->options(StudentRecruitment::RECRUITER_TYPES),
                Filter::make('dates')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $q, array $data) => $q
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('recruited_on', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('recruited_on', '<=', $d))),
            ])
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->link()
                    ->visible(fn () => RecruitmentInfo::canAccess())
                    ->url(fn (StudentRecruitment $r) => RecruitmentInfo::getUrl(['student' => $r->student_id])),
            ]);
    }
}
