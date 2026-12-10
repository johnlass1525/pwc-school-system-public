<?php

namespace App\Modules\Registrar\Filament\Resources\Subjects\Pages;

use App\Modules\Registrar\Filament\Resources\Subjects\SubjectResource;
use App\Modules\Registrar\Models\Subject;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Subject Maintenance: the entry form on top (Add saves the subject, as on the old page), then the list of existing
 * subjects with Edit and Delete on each row.
 */
class ManageSubjects extends ManageRecords
{
    protected static string $resource = SubjectResource::class;

    protected static ?string $title = 'Subject Maintenance';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        parent::mount();
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->model(Subject::class)->components([
            Section::make('New subject')
                ->description('Choose the department (College, Senior High, Junior High, Elementary or Preschool) the subject is for.')
                ->columns(['default' => 1, 'md' => 2])
                ->schema(SubjectResource::subjectFields()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('add')
                ->visible(fn (): bool => SubjectResource::canCreate())
                ->footer([
                    Actions::make([
                        Action::make('add')->label('Add subject')->icon(Heroicon::OutlinedPlus)->submit('add'),
                    ]),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    /** Save the entry as a new subject (Encoded by is the signed-in user). */
    public function add(): void
    {
        abort_unless(SubjectResource::canCreate(), 403);
        $subject = Subject::query()->create($this->form->getState());
        $this->form->fill();
        $this->resetTable();
        Notification::make()->success()->title("{$subject->code} added")->send();
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
