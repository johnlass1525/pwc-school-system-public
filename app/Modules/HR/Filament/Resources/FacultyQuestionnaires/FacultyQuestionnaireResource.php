<?php

namespace App\Modules\HR\Filament\Resources\FacultyQuestionnaires;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Filament\Resources\FacultyEvaluations\FacultyEvaluationResource;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\CreateFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\EditFacultyQuestionnaire;
use App\Modules\HR\Filament\Resources\FacultyQuestionnaires\Pages\ListFacultyQuestionnaires;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\HR\Services\FacultyQuestionnaireService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use UnitEnum;

class FacultyQuestionnaireResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = FacultyQuestionnaire::class;

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?string $navigationParentItem = 'Evaluation';

    protected static ?string $navigationLabel = 'Questionnaires';

    protected static ?string $modelLabel = 'questionnaire';

    public static function getNavigationParentItem(): ?string
    {
        return FacultyEvaluationResource::canAccess() ? parent::getNavigationParentItem() : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Questionnaire details')
                ->extraAttributes(['class' => 'pwc-evaluation-section'])
                ->schema([
                    TextInput::make('title')->label('Questionnaire name')->required()->maxLength(255),
                    Textarea::make('instructions')->label('Description and instructions')->rows(3)->maxLength(4000),
                ]),
            Section::make('Question groups')
                ->extraAttributes(['class' => 'pwc-evaluation-section'])
                ->schema([
                    Repeater::make('groups')->hiddenLabel()->defaultItems(1)->minItems(1)->required()
                        ->extraAttributes(['class' => 'pwc-question-groups'])
                        ->addActionLabel('Add group')->collapsible()->reorderableWithButtons()
                        ->itemLabel(fn (array $state): string => filled($state['title'] ?? null) ? $state['title'] : 'Question group')
                        ->schema([
                            TextInput::make('title')->label('Group title')->required()->maxLength(255)->live(onBlur: true),
                            Repeater::make('questions')->defaultItems(1)->minItems(1)->required()
                                ->extraAttributes(['class' => 'pwc-question-items'])
                                ->addActionLabel('Add question')->reorderableWithButtons()
                                ->columns(['default' => 1, 'md' => 3])
                                ->schema([
                                    Textarea::make('text')->label('Question')->required()->rows(2)->maxLength(1000)
                                        ->columnSpan(['default' => 1, 'md' => 2]),
                                    Select::make('type')->label('Answer type')->required()->default('rating')
                                        ->options(['rating' => 'Rating (1–5)', 'text' => 'Written answer']),
                                    Toggle::make('required')->label('Required answer')->default(true)->columnSpanFull(),
                                ]),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Questionnaires')
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Questionnaire name')->searchable()->wrap(),
                TextColumn::make('questionCount')->label('Questions')
                    ->state(fn (FacultyQuestionnaire $record): int => $record->questionCount()),
                TextColumn::make('status')->badge()
                    ->state(fn (FacultyQuestionnaire $record): string => $record->isLocked() ? 'Locked' : 'Draft')
                    ->color(fn (string $state): string => $state === 'Locked' ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Last updated')->date()->sortable(),
            ])
            ->recordActions([
                Action::make('preview')->icon(Heroicon::OutlinedEye)->authorize('view')
                    ->modalHeading(fn (FacultyQuestionnaire $record): string => $record->title)
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalContent(fn (FacultyQuestionnaire $record): View => view('hr::evaluation.questionnaire-preview', [
                        'questionnaire' => $record->definition(),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                EditAction::make(),
                Action::make('lock')->label('Lock')->icon(Heroicon::OutlinedLockClosed)->authorize('update')
                    ->requiresConfirmation()
                    ->modalHeading('Lock questionnaire')
                    ->modalDescription('Locking finalizes the questions and makes this questionnaire available for evaluations. The questionnaire becomes read-only.')
                    ->modalSubmitActionLabel('Lock questionnaire')
                    ->successNotificationTitle('Questionnaire locked')
                    ->action(function (FacultyQuestionnaire $record, Action $action): void {
                        app(FacultyQuestionnaireService::class)->lock($record);
                        $action->success();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFacultyQuestionnaires::route('/'),
            'create' => CreateFacultyQuestionnaire::route('/create'),
            'edit' => EditFacultyQuestionnaire::route('/{record}/edit'),
        ];
    }
}
