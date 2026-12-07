<?php

namespace App\Modules\Accounts\Filament\Pages;

use App\Modules\Accounts\Models\SystemBranding;
use App\Modules\Accounts\Support\PageAccess;
use App\Support\SchoolTheme;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SystemColorScheme extends Page
{
    protected static ?string $title = 'Set System Color Scheme';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('accounts.branding');
    }

    public function mount(): void
    {
        $theme = app(SchoolTheme::class);
        $this->form->fill([
            'system_name' => $theme->name(),
            'primary_color' => $theme->settings()->primary_color ?? SchoolTheme::MAROON[500],
            'accent_color' => $theme->accent(),
            'logo_path' => $theme->settings()->logo_path,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->model(app(SchoolTheme::class)->settings())->statePath('data')->components([
            Section::make('System identity')->schema([
                TextInput::make('system_name')->label('System name')->trim()->required()->maxLength(100),
                FileUpload::make('logo_path')->label('System logo')->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048)
                    ->rule('dimensions:max_width=2000,max_height=2000')
                    ->disk('public')->directory(SystemBranding::DIRECTORY)->visibility('public')
                    ->preventFilePathTampering()->imagePreviewHeight('120')
                    ->helperText('PNG or JPG up to 2 MB and 2,000 × 2,000 pixels. Remove the upload to use the default logo.')
                    ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                        $logo = $component->getUploadedFile($file, $storedFileNames);
                        if ($logo !== null) {
                            $logo['url'] = url('storage', explode('/', $file));
                        }

                        return $logo;
                    }),
            ]),
            Section::make('Theme colors')->columns(2)->schema([
                ColorPicker::make('primary_color')->label('Primary color')->hex()->required()->regex('/\A#[0-9a-fA-F]{6}\z/'),
                ColorPicker::make('accent_color')->label('Accent color')->hex()->required()->regex('/\A#[0-9a-fA-F]{6}\z/'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([
                EmbeddedSchema::make('form'),
                Actions::make([Action::make('save')->label('Save changes')->submit('save')]),
            ])->livewireSubmitHandler('save'),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        app(SchoolTheme::class)->save($this->form->getState());
        Notification::make()->success()->title('System branding saved')->send();

        $this->redirect(static::getUrl());
    }
}
