<?php

namespace App\Modules\Registrar\Filament\Pages\ChangeOfSubjects;

use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Schema;

/** Change of Subjects > Print New Student Load: the student's load after changes (subjects, units, sections, schedules). */
class PrintStudentLoad extends ChangeOfSubjectsPage
{
    use PrintsEnrollmentReport;

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Print New Student Load';

    protected static ?string $title = 'Student load';

    protected static ?string $slug = 'print-student-load';

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(['default' => 1, 'md' => 2])->components([
            ...$this->pickerComponents(),
            ...$this->studentAndLoad(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    protected function printPayload(): array
    {
        abort_unless($this->enrollment() !== null, 422, 'Choose the student first.');

        return ['subtitle' => $this->enrollment()->term->name, 'view' => 'registrar::change-of-subjects.load', 'data' => $this->loadData(withStudent: true), 'landscape' => true];
    }
}
