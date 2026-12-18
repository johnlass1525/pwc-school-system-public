<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Enums\ParameterScreen;
use App\Modules\Accounts\Services\AccountService;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\SchoolYear;
use App\Support\Filament\SchoolNavigation;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class SetParameters extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public ParameterScreen $screen = ParameterScreen::Birthday;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('accounts.parameters');
    }

    public static function canAccessScreen(ParameterScreen $screen): bool
    {
        return PageAccess::allowsPage($screen->permissionKey()) && (bool) auth()->user()?->can('accounts.parameters');
    }

    public function mount(): void
    {
        $screen = request()->query('screen');
        $screen = is_string($screen) ? ParameterScreen::tryFrom($screen) : null;
        abort_if($screen === null, 404);
        $this->screen = $screen;
        $this->hydrate();
        $this->form->fill(app(SystemParameters::class)->formData($this->screen));
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return $this->screen->label();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([Section::make()->schema($this->fields())]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([
            EmbeddedSchema::make('form'),
            Actions::make([Action::make('save')->label('Save changes')->submit('save')]),
        ])->livewireSubmitHandler('save')]);
    }

    public function save(): void
    {
        $this->hydrate();
        $data = $this->form->getState();

        if ($this->screen === ParameterScreen::Validity) {
            try {
                app(AccountService::class)->setValidity(auth()->user(), $this->staffAccounts()->findOrFail($data['account_id']), $data);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(collect($exception->errors())
                    ->mapWithKeys(fn (array $messages, string $field): array => ['data.'.$field => $messages])->all());
            }
        } else {
            app(SystemParameters::class)->save($this->screen, $data);
        }

        Notification::make()->success()->title('Settings saved')->send();
    }

    private function fields(): array
    {
        return match ($this->screen) {
            ParameterScreen::Birthday => [Textarea::make('message')->label('Birthday message')->trim()->maxLength(300)
                ->helperText('Use {name} to address the person. Leave blank to clear the greeting.')],
            ParameterScreen::Curriculum => [Select::make('locked_ids')->label('Locked curricula')->multiple()->searchable()
                ->options(fn () => Curriculum::query()->orderBy('code')->pluck('code', 'id')->all())->rule('array')
                ->helperText('Locked curricula stay available for advising and reports. Their details and subjects are protected from editing.')],
            ParameterScreen::Fees => [Select::make('locked_ids')->label('Locked school years')->multiple()->searchable()
                ->options(fn () => SchoolYear::query()->latest('starts_on')->pluck('name', 'id')->all())->rule('array')
                ->helperText('Lock tuition and other fee definitions for selected years. Existing fees remain available for assessments and payments.')],
            ParameterScreen::Security => [
                Toggle::make('employees_enabled')->label('Accept employee kiosk attendance'),
                Toggle::make('assistants_enabled')->label('Accept student assistant kiosk attendance'),
                Toggle::make('security_maintenance_enabled')->label('Accept Guard / Maintenance kiosk attendance'),
            ],
            ParameterScreen::Validity => [
                Select::make('account_id')->label('Staff account')->searchable()->required()->live()
                    ->options(fn () => $this->staffAccounts()->orderBy('name')->get(['id', 'name', 'username'])
                        ->mapWithKeys(fn (User $account): array => [$account->id => $account->name.' ('.$account->username.')'])->all())
                    ->afterStateUpdated(function (int|string|null $state, Set $set): void {
                        $account = $state ? $this->staffAccounts()->find($state) : null;
                        $set('valid_from', $account?->valid_from?->toDateString());
                        $set('valid_until', $account?->valid_until?->toDateString());
                    }),
                DatePicker::make('valid_from')->label('Valid from'),
                DatePicker::make('valid_until')->label('Valid through')->helperText('The last date on which the account can sign in.'),
            ],
            ParameterScreen::School => [
                TextInput::make('address')->label('School address')->trim()->maxLength(250),
                TextInput::make('contact')->label('Contact information')->trim()->maxLength(180),
                TextInput::make('deped_school_id')->label('DepEd school ID')->trim()->maxLength(30),
                TextInput::make('registrar_name')->label('Registrar name')->trim()->maxLength(120),
                TextInput::make('principal_name')->label('Principal name')->trim()->maxLength(120),
            ],
            ParameterScreen::Links => [Select::make('hidden')->label('Hide sidebar modules or submodules')->multiple()->searchable()
                ->options(SchoolNavigation::visibilityOptions())->rule('array')],
            ParameterScreen::Advising => [
                Toggle::make('block_requires_section')->label('Require a section for Senior High and College block enrollment'),
                Toggle::make('subjects_require_schedule')->label('Require a class schedule for Senior High and College subjects'),
            ],
            ParameterScreen::Other => [
                Select::make('paper')->label('Default document paper size')->options(['letter' => 'Letter', 'legal' => 'Legal', 'a4' => 'A4'])
                    ->required()->rule(Rule::in(['letter', 'legal', 'a4'])),
                TextInput::make('hours_per_lec_unit')->label('Lecture contact hours per unit')->numeric()->minValue(1)->maxValue(1000)->required(),
                TextInput::make('hours_per_lab_unit')->label('Laboratory contact hours per unit')->numeric()->minValue(1)->maxValue(1000)->required(),
            ],
        };
    }

    /** @return Builder<User> */
    private function staffAccounts(): Builder
    {
        return User::query()->whereKeyNot(auth()->id())->whereDoesntHave('roles', fn (Builder $query): Builder => $query->where('name', 'super_admin'));
    }
}
