<?php

namespace App\Modules\Registrar\Filament\Resources\SchoolYears\Pages;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\SchoolYears\SchoolYearResource;
use App\Modules\Registrar\Models\DepartmentSignatory;
use App\Modules\Registrar\Services\SignatoryService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;

class ListSchoolYears extends ListRecords
{
    protected static string $resource = SchoolYearResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->signatoriesAction(),
            CreateAction::make(),
        ];
    }

    /**
     * Signatories printed on documents, per department: the head (Principal / Dean) and the registrar. Blank names
     * use SCHOOL_PRINCIPAL / SCHOOL_REGISTRAR from .env.
     */
    private function signatoriesAction(): Action
    {
        return Action::make('signatories')
            ->label('Signatories')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn () => (bool) auth()->user()?->can('registrar.setup'))
            ->modalHeading('Signatories on printed documents')
            ->modalDescription('Report cards, transcripts, certificates and checklists are signed by the head and the registrar of the student\'s department. Leave a name blank to use the school-wide name.')
            ->modalWidth('4xl')
            ->fillForm(fn () => collect(Department::cases())->mapWithKeys(function (Department $d) {
                $row = DepartmentSignatory::query()->where('department', $d)->first();

                return [$d->value => [
                    'head_title' => $row?->head_title ?? ($d === Department::College ? 'Dean' : 'Principal'),
                    'head_name' => $row?->head_name,
                    'registrar_name' => $row?->registrar_name,
                ]];
            })->all())
            ->schema(collect(Department::cases())->map(fn (Department $d) => Section::make($d->getLabel())
                ->compact()
                ->schema([
                    Grid::make(3)->schema([
                        TextInput::make("{$d->value}.head_title")->label('Head title')->required()->maxLength(80),
                        TextInput::make("{$d->value}.head_name")->label('Head name')->maxLength(150)
                            ->placeholder(config('school.principal_name') ?: 'School-wide principal'),
                        TextInput::make("{$d->value}.registrar_name")->label('Registrar')->maxLength(150)
                            ->placeholder(config('school.registrar_name') ?: 'School-wide registrar'),
                    ]),
                ]))->all())
            ->action(function (array $data) {
                abort_unless(auth()->user()?->can('registrar.setup'), 403);
                app(SignatoryService::class)->save($data);
                Notification::make()->success()->title('Signatories saved')->send();
            });
    }
}
