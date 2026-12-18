<?php

namespace Tests\Feature\Students;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;

class StudentAccessTest extends StudentTestCase
{
    public function test_registrar_can_open_student_pages(): void
    {
        $this->actingAs($this->userWithRole('registrar'));
        $student = Student::factory()->create();

        $this->get(StudentResource::getUrl('index'))->assertOk();
        $this->get(StudentResource::getUrl('create'))->assertOk();
        $this->get(StudentResource::getUrl('view', ['record' => $student]))->assertOk()->assertSee($student->student_no);
        $this->get(StudentResource::getUrl('edit', ['record' => $student]))->assertOk();
    }

    public function test_cashier_can_view_but_not_create_or_edit(): void
    {
        // A cashier given the student records page (cashiers have no Admission pages of their own).
        $this->actingAs($this->userWithRole('cashier')->givePermissionTo(PageAccess::permission('students.students')));
        $student = Student::factory()->create();

        $this->get(StudentResource::getUrl('index'))->assertOk();
        $this->get(StudentResource::getUrl('create'))->assertForbidden();
        $this->get(StudentResource::getUrl('edit', ['record' => $student]))->assertForbidden();
    }

    public function test_user_without_a_role_cannot_enter_the_panel(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(StudentResource::getUrl('index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(StudentResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_super_admin_passes_every_check(): void
    {
        $this->actingAs($this->userWithRole('super_admin'));

        $this->get(StudentResource::getUrl('create'))->assertOk();
    }
}
