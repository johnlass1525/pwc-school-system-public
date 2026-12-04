<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Filament\Resources\Curricula\Pages\CreateCurriculum;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use Livewire\Livewire;

/** Senior High curricula are Private or Public; a student's curriculum follows their last school. */
class SeniorHighCurriculumClassTest extends RegistrarTestCase
{
    public function test_senior_high_curricula_are_private_or_public(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $techPro = Program::query()->where('code', 'TECH PRO')->sole();
        $bsit = $this->program('BSIT', \App\Modules\Registrar\Enums\Department::College);

        $form = Livewire::test(CreateCurriculum::class)->fillForm(['level' => 'bed', 'department' => 'senior_high', 'program_id' => $techPro->id]);
        $form->assertFormSet(['class_schedule' => 'private'])
            ->assertFormFieldExists('class_schedule', fn ($field) => array_keys($field->getOptions()) === ['private', 'public']);
        $form->fillForm(['level' => 'bed', 'department' => 'senior_high', 'program_id' => $techPro->id, 'class_schedule' => 'public', 'year_from' => 2026, 'year_to' => 2027])
            ->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateCurriculum::class)->fillForm(['level' => 'bed', 'department' => 'senior_high', 'program_id' => $techPro->id, 'class_schedule' => 'private', 'year_from' => 2026, 'year_to' => 2027])
            ->call('create')->assertHasNoFormErrors();

        $public = Curriculum::query()->where('program_id', $techPro->id)->where('class_schedule', ClassSchedule::Public)->sole();
        $private = Curriculum::query()->where('program_id', $techPro->id)->where('class_schedule', ClassSchedule::Private)->sole();
        $this->assertSame(['TECH PRO-PUB-2026', 'TECH PRO Public Curriculum 2026-2027'], [$public->code, $public->name]);

        // College keeps Regular / Evening.
        Livewire::test(CreateCurriculum::class)->fillForm(['level' => 'college', 'program_id' => $bsit->id])
            ->assertFormFieldExists('class_schedule', fn ($field) => array_keys($field->getOptions()) === ['regular', 'evening']);

        // Registering a Tech Pro student: the curriculum follows the last school (Private / Public).
        $form = Livewire::test(CreateStudent::class)->fillForm(['level' => 'bed', 'program_id' => $techPro->id]);
        $this->assertSame($private->id, (int) $form->get('data.curriculum_id'), 'private by default');
        $form->fillForm(['public_school' => true]);
        $this->assertSame($public->id, (int) $form->get('data.curriculum_id'), 'public school student');
        $form->fillForm(['public_school' => false]);
        $this->assertSame($private->id, (int) $form->get('data.curriculum_id'), 'back to private');
    }
}
