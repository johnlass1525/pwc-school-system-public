<?php

namespace Tests\Feature\Registrar;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Filament\Resources\Subjects\Pages\ManageSubjects;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Students\Enums\Sex;
use Livewire\Livewire;

/** Registrar setup > Subject Maintenance, like the old system's SUBJECTS MAINTENANCE PAGE. */
class SubjectMaintenanceTest extends RegistrarTestCase
{
    public function test_subjects_are_added_from_the_entry_form_and_listed_like_the_old_page(): void
    {
        $registrar = $this->userWithRole('registrar');
        $this->actingAs($registrar);
        $math = Subject::query()->create(['code' => 'MATH7', 'name' => 'Mathematics 7', 'department' => Department::JuniorHigh]);
        $bio = Subject::query()->create(['code' => 'BIO 101', 'name' => 'General Biology', 'department' => Department::College]);

        // Entry form on top: department, code, title, category, group, min / max students, gender specific; Add saves.
        $page = Livewire::test(ManageSubjects::class)
            ->assertSee(['Subject Maintenance', 'New subject', 'Gender specific (if applicable)', 'List of existing subjects', 'Total subjects: 2'])
            ->assertActionDoesNotExist('create')
            ->fillForm([
                'department' => Department::College->value, 'code' => 'PE 101', 'name' => 'Physical Fitness', 'category' => 'PE 1',
                'subject_group' => 'PE', 'min_students' => 1, 'max_students' => 45, 'gender' => Sex::Female->value, 'lec_units' => 2,
            ])
            ->call('add')
            ->assertHasNoFormErrors()
            ->assertNotified('PE 101 added')
            ->assertFormSet(['code' => null]);
        $pe = Subject::query()->where('code', 'PE 101')->sole();
        $this->assertSame([Department::College, 'PE 1', 'PE', 1, 45, Sex::Female, $registrar->id],
            [$pe->department, $pe->category, $pe->subject_group, $pe->min_students, $pe->max_students, $pe->gender, $pe->encoded_by]);

        // A duplicate code is refused.
        $page->fillForm(['department' => Department::College->value, 'code' => 'PE 101', 'name' => 'Again'])->call('add')
            ->assertHasFormErrors(['code' => 'unique']);

        // The list: columns as on the old page, filtered by department and by the code's first letter.
        $page->assertSeeInOrder(['Subject Code', 'Subject Name', 'Subject Category', 'Subject Group', 'Encoded By', 'Min Stud', 'Max Stud', 'Gender'])
            ->assertCanSeeTableRecords([$math, $bio, $pe])
            ->assertSee($registrar->name)
            ->filterTable('department', Department::College->value)
            ->assertCanSeeTableRecords([$bio, $pe])->assertCanNotSeeTableRecords([$math])
            ->resetTableFilters()
            ->filterTable('code_starts', ['from' => 'M', 'to' => 'P'])
            ->assertCanSeeTableRecords([$math, $pe])->assertCanNotSeeTableRecords([$bio])
            ->resetTableFilters()
            ->searchTable('Biology')
            ->assertCanSeeTableRecords([$bio])->assertCanNotSeeTableRecords([$math, $pe]);

        // Print list, with the same filters.
        $this->get(route('documents.subject-list', ['department' => 'college', 'from' => 'P']))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
