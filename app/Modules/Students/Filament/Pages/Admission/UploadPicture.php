<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

/** Admission > Student's Info Mgmt > Upload/Delete Picture: a student's ID picture (the photo on their record). */
class UploadPicture extends AdmissionDropdownPage
{
    use PicksStudent;

    protected static ?string $navigationParentItem = "Student's Info Mgmt";

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Upload/Delete Picture';

    protected static ?string $title = 'Upload/Delete Picture';

    protected static ?string $slug = 'admission/student-picture';

    protected static string $permission = 'students.update';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $student = request()->integer('student') ?: null;
        $this->form->fill(['student_id' => $student]);
        $this->loadPhoto();
    }

    private function loadPhoto(): void
    {
        $this->form->fill(['student_id' => $this->data['student_id'] ?? null, 'photo' => $this->student()?->photo_path]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            $this->studentSelect()->afterStateUpdated(fn () => $this->loadPhoto()),
            Section::make('Picture')
                ->visible(fn () => $this->student() !== null)
                ->schema([
                    FileUpload::make('photo')
                        ->label(fn () => $this->student()?->full_name)
                        ->image()
                        ->avatar()
                        ->imageEditor()
                        ->disk('public')
                        ->directory('student-photos')
                        ->maxSize(2048)
                        ->helperText('JPG or PNG, up to 2 MB.'),
                    Text::make(fn () => $this->student()?->photo_path ? '' : 'No picture yet.'),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('save')->label('Save picture')->icon(Heroicon::OutlinedArrowUpTray)
                    ->action(fn () => $this->save()),
                Action::make('deletePicture')->label('Delete picture')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('The picture is removed from the student\'s record.')
                    ->visible(fn () => filled($this->student()?->photo_path))
                    ->action(fn () => $this->deletePicture()),
            ])->visible(fn () => $this->student() !== null),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        $student = $this->student();
        abort_unless($student !== null, 404);
        $path = $this->form->getState()['photo'] ?? null;
        $old = $student->photo_path;
        $student->update(['photo_path' => $path]); // audited
        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }
        Notification::make()->success()->title($path ? 'Picture saved' : 'Picture removed')->send();
        $this->loadPhoto();
    }

    public function deletePicture(): void
    {
        abort_unless(self::canAccess(), 403);
        $student = $this->student();
        abort_unless($student !== null, 404);
        if ($student->photo_path) {
            Storage::disk('public')->delete($student->photo_path);
        }
        $student->update(['photo_path' => null]); // audited
        Notification::make()->success()->title('Picture deleted')->send();
        $this->loadPhoto();
    }
}
