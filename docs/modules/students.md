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
- **Temporary ID, then official number** (user request 2026-12-18): Registration gives the student a **temporary ID**: the
  two-digit school year then 6 random digits, e.g. `26483920` for SY 2026-2027 (`StudentNumberService::nextTemporary`,
  never one already used by any student, archived ones included), and
  `is_temporary`. The student is not official yet: the cashier takes the downpayment on the temporary ID, and the first
  enrollment (Advise / enroll, block or irregular) issues the official `YY-NNNN-NNN` number (`StudentService::makeOfficial`,
  audited); the temporary ID stays in `temporary_no` (searchable, shown on the profile). **Search > Temporary Students**
  lists students still on a temporary ID, with **Delete** for those who did not pursue enrolling: it archives the record
  (soft delete, so the ID is never reused) and is refused once enrolled or while an official receipt of theirs is valid
  (cancel or refund the downpayment first). Students registered before this change keep their numbers. Old students
  (Create Old Student Basic Information) keep the ID typed from the old records.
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
Laid out like the old system's admission menu (2026-12-14; Requirements and Admission Schedules left out). Order:
Courses Offered, Courses Curriculum, Courses Fees, Accredited Schools List, Registration, **Student's Info Mgmt** dropdown
(View/Edit Information, Upload/Delete Picture, Create Old Student Basic Information, Change Student's Critical Information,
Recruitment Info), **Search** dropdown (Students, Temporary Students, OLD Stud Enrollment Progress, Recruitment Listing).
Pages are in `app/Modules/Students/Filament/Pages/Admission/`; each has a page access (`page.students.*`, given to the
roles that open Registration & student records) and needs students.view (Upload/Delete Picture and Recruitment Info
students.update, Create Old Student students.create).
- **Courses Offered**: read-only list of the courses and strands (code, title, major, department, class, curricula count, offered); kept on Courses & Strands.
- **Courses Curriculum** (old system's "Courses Curriculum Maintenance with Lab Fee"): pick Programs (Baccalaureate (College) / Senior High), Course, Major (when the course has several) and Curriculum year (latest preselected); **Proceed** shows that curriculum as the prospectus (same layout as Registrar > Curriculum view: year → semester → code, title, lec / lab hours and units, prerequisites, totals, electives) plus a **Lab fee** column: the subject's hands-on / lab fees for the current S.Y. (the course's own list in that category, else All courses). Print opens the prospectus PDF (registrar.view). Read only.
- **Courses Fees** (old system's "Course Fee"): estimated assessment, nothing saved. Pick course (Major shown when the course has several), year, S.Y. / term, Old student?, and Cur. Year (latest preselected); **Proceed** lists that year level and semester's curriculum subjects, ticked: code, title, lec / lab units, subject fee (units × per-unit tuition; 0 for excluded subjects), hands-on / lab fee (per-subject fees covering it), total subject fee. Unticking a subject leaves it out. TOTAL LOAD UNITS and TOTAL ASSESSMENT (tuition + misc + other charges) use the real assessment rules (`AssessmentService::estimate`: same fee list, new / old student charges, charged-once fees); a Fee breakdown and Print are below. Checked against the old system: BSIT 1st year 1st sem 2026-2027, C.Y. 2020-2021, new = Php 33,850.69.
- **Accredited Schools List**: read-only list of the active accredited schools; kept on Registrar > Schools Accredited.
- **Upload/Delete Picture**: pick a student, upload (JPG/PNG up to 2 MB, `public` disk `student-photos/`) or delete their picture; the old file is removed. Audited (`photo_path`).
- **Create Old Student Basic Information** (old system's "Old Student Manual Registration Page"): first the **Operation**, as on the old "Old Student Information Management" main page: **Basic Education** (Year level entry Preschool to Grade 12; Grade 11/12 also asks Strand, Curr. Year and Term; below that the full year is recorded) or **Higher Education** (College course, Major, Curr. Year, Year level entry, Term); Go back returns to the choice. Then enter the **Student ID** from the old records and Proceed (3-20 letters / numbers / dashes; refused if any student, deleted ones included, has it); then Course, Major (when several), Curr. Year (latest preselected), Year level entry, Term and School Year (from-to) of that old record (not the current enrollment), Student Entry status (Cross Enrollee preselected, as in the old page), Gender, last / first / middle name. **Save** creates the student (active, regular; audited) and clears the form for the next one, with an Open record link; **Clear** empties it. The entry semester is linked when that S.Y. is in the system; the S.Y. and term are always written in the entry remarks.
- **Recruitment Info**: per student (one record, `student_recruitments`, audited): how they learned of the school (source), recruiter type and name, date, remarks.
- **Search > Students**: search by student no. / name; course, year level, status, last semester enrolled. **Temporary Students**: registered, never enrolled (newest first; Enroll link). **OLD Stud Enrollment Progress**: active students enrolled in an earlier term, with their progress in the chosen term: not yet enrolled / enrolled, not assessed / assessed, no payment / with payment (valid OR line on the enrollment); filterable. **Recruitment Listing**: the recruitment records, filter by source, recruiter type and date.
- **Registration**: register a new student (personal info, contact, photo, course and curriculum, **Admission** details: entry status, year level, regularity, date admitted, S.Y./semester admitted, last school, previous course; parents/guardians).
  - **Existing students while typing** (2026-12-07): after 2 letters of the last name, a box under the name lists up to 8 students already in the system whose last name starts with the typed text (narrowed by the first name once typed): name, student no., birthdate, year level / course and status. The name opens the record in a new tab, so the encoder can stop instead of registering the student twice (`StudentService::similarNames`). Shown on Registration only, not when editing.
- **View/Edit Information** (formerly Student records): the student list and profiles. The normal Edit page changes personal details only; course and curriculum are locked there.
- **Change Student's Critical Information** (`students.critical`; registrar role): pick a student, see the current school record, then choose an operation (as in the old system):
  - Change Student ID (unique among all students, 3-20 letters/numbers/dashes, or generate a new one)
  - Change Student Entry Status Information
  - Change Student Entry Information (Other): date admitted, S.Y./semester admitted, last school, S.Y. last attended, previous course, remarks
  - Change Student's Year level Information (must match the course's department)
  - Manage Student's Course, SY/SEM Information: course + curriculum from now on, and optionally correct one S.Y./semester enrollment: the current semester even with encoded grades, other semesters only if they have no grades yet (2026-12-11); its subject load and grades are not changed. Re-assess the semester afterwards so its tuition follows the new course (e.g. BSIT -> BSIT - EP evening rate). A year level from another department is cleared.
  - Manage Student's Regularity Status (the enroll form starts on Irregular load for irregular students)
  - Every change needs a **reason** and is listed in the page's **Change history** (also in the audit log). The student profile has a "Change critical info." button.
- The enroll form starts from the student's record: year level and load type (regular → block, irregular → irregular).

## Screens (Filament, menu group "Admission")
- **Student list**: search by name / student no. / LRN, filter by status, sex, trashed; global search in the top bar
- **Register student**: personal info, contact, photo, and parents/guardians in one form; redirects to the profile showing the new student number
- **Student profile**: details, photo, age, and a Parents / guardians tab (add new, link existing, edit, unlink, mark primary)
- **Edit student**: same fields plus status

## Student Portal

- Admission sets up the Student Portal account automatically. Staff share a private setup link with the student, who uses their ID for both fields on the sign-in page and chooses a new username and password before the portal opens. Existing personal passwords continue to work.
- **One sign-in page** (user request 2026-12-18, `App\Filament\Auth\Login`, at `/admin/login`): students, parents, faculty and staff all sign in on the same form, with no portal tabs. A staff username opens Administration (faculty with only the Teacher role: the Faculty Portal); otherwise the student, then the parent, account of that username is tried with the Student / Parent Portal rules (first-time setup, temporary passwords, failed-attempt counts). When a student and a parent share a username, the account the password is for opens. `/student/login`, `/parent/login` and `/faculty/login` forward to it. The Student Portal uses the system sidebar and header with its own enrollment, account, and academic pages. **Student Account → Faculty Evaluation** opens the student's open instructor evaluations (no separate sign-in; the sign-in page no longer links the evaluation sign-in).
- Students may use any characters in an available username. Sign-in is case-insensitive and Student Password displays the username as chosen. Personal passwords require at least six characters and are stored as hashes.
- Authorized staff use **System Administration → User Management → Student Password** to view the password status, reset the login ID, issue a six-digit temporary password, or clear the retry count. The temporary password is stored encrypted for staff to view after reloading the page. It stays valid until the student sets new credentials or staff reset it and locks after five failed attempts. Student sign-in is separate from staff sign-in.
- For accounts that use the student ID for both credentials, staff can pause or resume setup with **Allow username and password setup**. The student uses the private setup link before choosing new credentials.
- Enrollment shows the student's enrollment and subject load. Student Account groups Ledger and Periodic Dues. Academic Performance groups Check List, Class Assignment, Class Attendance, Campus Attendance, Awards/Achievements, Field Work Profile/OJT, and Grading Per Exam Period.
- The portal is read-only. Enrollment-based pages have separate **School Year** and **Semester** selectors limited to the student's own enrollments. **Grading Per Exam Period** shows each period as soon as the Registrar verifies its sheet. The final grade and remark appear when all required periods are verified. The checklist uses verified and released results.
- **Class Attendance** groups the student's recorded subject attendance by date in the selected semester, newest first. Separate meetings show their own status, and a day stays together when paging.
- **Check List** shows the student's residency evaluation, with course and curriculum year, academic standing, units taken, and GWA for point-based programs. It groups curriculum subjects by year level and semester, shows required and credited units per group, and highlights passing, partial-credit, and failing results. The average uses the released final grades for the student's current academic department.

## Parent Portal

- Parents sign in on the same page. Staff register or reset a guardian’s account with a temporary username and password. After signing in with them, the guardian must choose a personal username and password before opening student records. The system stores password hashes and invalidates the temporary credentials after setup. For an account that was waiting on a setup link, staff can issue temporary credentials from **Parent Accounts**.
- Parents see the same read-only enrollment, account, attendance and academic records as the Student Portal and can switch between active students linked to their guardian record. Grade visibility follows the same Registrar verification and release rules. Removing a guardian link removes visibility of that student immediately.

## Services
- `StudentNumberService::next(?year)`
- `StudentService::register(data, guardians)`, `addGuardian(student, data)`, `setPrimaryGuardian(student, guardian)`, `changeStatus(student, status)`
