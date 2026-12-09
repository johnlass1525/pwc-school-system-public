# Students Module

Status: **built** (v1). Code in `app/Modules/Students/`, migrations in `database/migrations/students/`, tests in `tests/Feature/Students/`.

## Data
- **students**: student_no (unique, issued by the system), lrn (DepEd LRN, 12 digits, optional, unique), program_id + curriculum_id (Senior High / College course and curriculum version, see registrar.md; on the form: Course → Class Regular/Evening (only for courses with evening curricula) → Curriculum year, listed by year only, e.g. 2025-2026), last/first/middle name, suffix, birthdate, sex, nationality (blank = Filipino; used for fees charged only to foreign students), address, contact_no, email, photo_path, status, soft deletes
- **School record** (on students; changed only on Change critical info.): entry_status (new student, transferee, returnee, shiftee, cross-enrollee, second courser), regularity (regular / irregular), grade_level_id (current year level standing; set automatically to the level of each new enrollment), admitted_on, entry_term_id (S.Y. / semester admitted), last_school, last_school_year, public_school (from a public school: Senior High "(Public)" tuition), previous_course, entry_remarks
- **student_record_changes**: every change made on Change critical info.: operation, old and new values, reason, who, when. Not editable.
- **DepEd learner information** (on students, section "DepEd learner information" of the student form; added 2026-12-07 for SF1 and SF10): birthplace, mother_tongue, ethnic_group (IP), religion, address parts house_street / barangay / city / province (the full `address` stays), and the previous school's last_school_deped_id, last_school_address, last_school_average, last_school_completed_on (SF10 eligibility). All optional.
- **guardians**: last/first/middle name, contact_no, email, address, occupation, soft deletes
- **guardian_student** (pivot): relationship (mother, father, guardian, grandparent, sibling, other), is_primary. One guardian can be linked to several students (siblings).
- **student_number_sequences**: no longer used (was for the old sequential numbers)

## Decisions
- **Student number format:** `YY-NNNN-NNN` (e.g. `26-3464-372`): the two-digit start year of the current school year (SY 2026-2027 → 26; the calendar year if no school year is set), then 4 and 3 random digits. Each number is checked against all students, including archived ones, so it never repeats (plus a unique index). Issued by `StudentNumberService`; not editable in the UI. Students registered before this change keep their old `2026-00001`-style numbers.
- **Status values:** active, inactive, graduated, dropped. New students start as active; status can be changed on the edit page.
- **One primary guardian** per student (the default contact). Setting a new primary clears the old one (`StudentService::setPrimaryGuardian`).
- **No hard deletes:** delete = soft delete (restorable). Force delete is disabled in the policy.
- **Audit:** Student and Guardian changes are recorded in the `audits` table (owen-it/laravel-auditing), including who made the change.
- **Grade level** is not stored on the student. It comes from the student's enrollment (Registrar). The student list has a "Grade level (current school year)" filter, and the profile has an Enrollment history tab.

## Permissions
`students.view`, `students.create`, `students.update`, `students.delete`, `students.critical` (change the school record).
Roles (see `RolesAndPermissionsSeeder`): registrar = all; cashier, accountant = view; super_admin = everything.

## Admission menu
- **Registration**: register a new student (personal info, contact, photo, course and curriculum, **Admission** details: entry status, year level, regularity, date admitted, S.Y./semester admitted, last school, previous course; parents/guardians).
  - **Existing students while typing** (2026-12-07): after 2 letters of the last name, a box under the name lists up to 8 students already in the system whose last name starts with the typed text (narrowed by the first name once typed): name, student no., birthdate, year level / course and status. The name opens the record in a new tab, so the encoder can stop instead of registering the student twice (`StudentService::similarNames`). Shown on Registration only, not when editing.
- **Student records**: the student list and profiles. The normal Edit page changes personal details only; course and curriculum are locked there.
- **Change critical info.** (`students.critical`; registrar role): pick a student, see the current school record, then choose an operation (as in the old system):
  - Change Student ID (unique among all students, 3-20 letters/numbers/dashes, or generate a new one)
  - Change Student Entry Status Information
  - Change Student Entry Information (Other): date admitted, S.Y./semester admitted, last school, S.Y. last attended, previous course, remarks
  - Change Student's Year level Information (must match the course's department)
  - Manage Student's Course, SY/SEM Information: course + curriculum from now on, and optionally correct one S.Y./semester enrollment (only if it has no grades yet; its subject load is not changed). A year level from another department is cleared.
  - Manage Student's Regularity Status (the enroll form starts on Irregular load for irregular students)
  - Every change needs a **reason** and is listed in the page's **Change history** (also in the audit log). The student profile has a "Change critical info." button.
- The enroll form starts from the student's record: year level and load type (regular → block, irregular → irregular).

## Screens (Filament, menu group "Admission")
- **Student list**: search by name / student no. / LRN, filter by status, sex, trashed; global search in the top bar
- **Register student**: personal info, contact, photo, and parents/guardians in one form; redirects to the profile showing the new student number
- **Student profile**: details, photo, age, and a Parents / guardians tab (add new, link existing, edit, unlink, mark primary)
- **Edit student**: same fields plus status

## Student Portal

- Admission sets up the Student Portal account automatically. Staff share a private setup link with the student, who uses their ID for both fields at `/student/login` and chooses a new username and password before the portal opens. Existing personal passwords continue to work.
- **Student/Parent** on the shared sign-in card opens this portal. The Student Portal uses the system sidebar and header with its own enrollment, account, and academic pages.
- Students may use any characters in an available username. Sign-in is case-insensitive and Student Password displays the username as chosen. Personal passwords require at least six characters and are stored as hashes.
- Authorized staff use **System Administration → User Management → Student Password** to view the password status, reset the login ID, issue a six-digit temporary password, or clear the retry count. The temporary password is stored encrypted for staff to view after reloading the page. It stays valid until the student sets new credentials or staff reset it and locks after five failed attempts. Student sign-in is separate from staff sign-in.
- For accounts that use the student ID for both credentials, staff can pause or resume setup with **Allow username and password setup**. The student uses the private setup link before choosing new credentials.
- Enrollment shows the student's enrollment and subject load. Student Account groups Ledger and Periodic Dues. Academic Performance groups Check List, Class Assignment, Class Attendance, Campus Attendance, Awards/Achievements, Field Work Profile/OJT, and Grading Per Exam Period.
- The portal is read-only. Enrollment-based pages have separate **School Year** and **Semester** selectors limited to the student's own enrollments. **Grading Per Exam Period** shows each period as soon as the Registrar verifies its sheet. The final grade and remark appear when all required periods are verified. The checklist uses verified and released results.
- **Class Attendance** groups the student's recorded subject attendance by date in the selected semester, newest first. Separate meetings show their own status, and a day stays together when paging.
- **Check List** shows the student's residency evaluation, with course and curriculum year, academic standing, units taken, and GWA for point-based programs. It groups curriculum subjects by year level and semester, shows required and credited units per group, and highlights passing, partial-credit, and failing results. The average uses the released final grades for the student's current academic department.

## Services
- `StudentNumberService::next(?year)`
- `StudentService::register(data, guardians)`, `addGuardian(student, data)`, `setPrimaryGuardian(student, guardian)`, `changeStatus(student, status)`
