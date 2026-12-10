<?php

namespace App\Modules\Registrar\Filament\Pages\RegistrarReports;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\RegistrarMessage;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Registrar > Reports > Message System: messages from the registrar shown on the student portal, to every student or
 * to one department, course / strand or year level, from a start date to an end date (both optional).
 */
class MessageSystem extends RegistrarReport
{
    protected static ?string $title = 'Message System';

    protected static ?string $slug = 'registrar-reports/messages';

    public function table(Table $table): Table
    {
        return $table
            ->query(RegistrarMessage::query()->with(['program', 'gradeLevel', 'poster']))
            ->heading('Messages to students')
            ->description('Shown on the student portal to the students they are for, between the start and end dates.')
            ->defaultSort('created_at', 'desc')
            ->paginated([15, 30, 50])->defaultPaginationPageOption(15)
            ->emptyStateHeading('No messages yet')
            ->columns([
                TextColumn::make('title')->searchable()->wrap()->description(fn (RegistrarMessage $record) => str($record->body)->limit(120)),
                TextColumn::make('for')->label('For')->wrap()
                    ->state(fn (RegistrarMessage $record) => collect([$record->department?->getLabel(), $record->program?->code, $record->gradeLevel?->name])->filter()->implode(' · ') ?: 'All students'),
                TextColumn::make('starts_on')->label('From')->date('M j, Y')->placeholder('-'),
                TextColumn::make('ends_on')->label('Until')->date('M j, Y')->placeholder('-'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('poster.name')->label('Posted by')->placeholder('-')
                    ->description(fn (RegistrarMessage $record) => $record->created_at?->format('M j, Y')),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Active')])
            ->headerActions([
                CreateAction::make()->label('New message')->model(RegistrarMessage::class)->schema($this->fields())
                    ->mutateDataUsing(fn (array $data) => [...$data, 'posted_by' => auth()->id()])
                    ->visible(fn () => static::canChange()),
            ])
            ->recordActions([
                EditAction::make()->schema($this->fields())->visible(fn () => static::canChange()),
                DeleteAction::make()->label('Remove')->visible(fn () => static::canChange()),
            ]);
    }

    /** @return list<Component> */
    private function fields(): array
    {
        return [
            TextInput::make('title')->required()->maxLength(255),
            Textarea::make('body')->label('Message')->required()->rows(5)->maxLength(5000),
            Grid::make(3)->schema([
                Select::make('department')->options(Department::class)->placeholder('All departments'),
                Select::make('program_id')->label('Course / strand')->placeholder('All courses')->searchable()
                    ->options(fn () => Program::query()->orderBy('code')->pluck('code', 'id')->all()),
                Select::make('grade_level_id')->label('Year level')->placeholder('All year levels')
                    ->options(fn () => GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
                DatePicker::make('starts_on')->label('Show from'),
                DatePicker::make('ends_on')->label('Show until')->afterOrEqual('starts_on'),
                Toggle::make('is_active')->label('Active')->default(true)->inline(false),
            ]),
        ];
    }
}
