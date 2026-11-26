# Students Module

Status: **built** (v1). Code in `app/Modules/Students/`, migrations in `database/migrations/students/`, tests in `tests/Feature/Students/`.

## Data
- **students**: student_no (unique, issued by the system), lrn (DepEd LRN, 12 digits, optional, unique), program_id + curriculum_id (Senior High / College course and curriculum version, see registrar.md), last/first/middle name, suffix, birthdate, sex, address, contact_no, email, photo_path, status, soft deletes
- **guardians**: last/first/middle name, contact_no, email, address, occupation, soft deletes
- **guardian_student** (pivot): relationship (mother, father, guardian, grandparent, sibling, other), is_primary. One guardian can be linked to several students (siblings).
- **student_number_sequences**: one row per year holding the last issued number

## Decisions
- **Student number format:** `YYYY-NNNNN` (e.g. `2026-00001`), restarting at 00001 every calendar year. Issued by `StudentNumberService` inside a row lock, so two people saving at once never get the same number. Not editable in the UI.
- **Status values:** active, inactive, graduated, dropped. New students start as active; status can be changed on the edit page.
- **One primary guardian** per student (the default contact). Setting a new primary clears the old one (`StudentService::setPrimaryGuardian`).
- **No hard deletes:** delete = soft delete (restorable). Force delete is disabled in the policy.
- **Audit:** Student and Guardian changes are recorded in the `audits` table (owen-it/laravel-auditing), including who made the change.
- **Grade level** is not stored on the student. It comes from the student's enrollment (Registrar). The student list has a "Grade level (current school year)" filter, and the profile has an Enrollment history tab.

## Permissions
`students.view`, `students.create`, `students.update`, `students.delete`.
Roles (see `RolesAndPermissionsSeeder`): registrar = all; cashier, accountant = view; super_admin = everything.

## Screens (Filament, menu group "Students")
- **Student list**: search by name / student no. / LRN, filter by status, sex, trashed; global search in the top bar
- **Register student**: personal info, contact, photo, and parents/guardians in one form; redirects to the profile showing the new student number
- **Student profile**: details, photo, age, and a Parents / guardians tab (add new, link existing, edit, unlink, mark primary)
- **Edit student**: same fields plus status

## Services
- `StudentNumberService::next(?year)`
- `StudentService::register(data, guardians)`, `addGuardian(student, data)`, `setPrimaryGuardian(student, guardian)`, `changeStatus(student, status)`
