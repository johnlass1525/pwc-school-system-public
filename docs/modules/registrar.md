# Registrar Module

Status: **built**: setup, enrollment, grade encoding, report cards, transcripts, certificates, class list export.
Code in `app/Modules/Registrar/`, migrations in `database/migrations/registrar/`, tests in `tests/Feature/Registrar/`, grading rules in `config/grading.php`, school details for printouts in `config/school.php`, PDF templates in `app/Modules/Registrar/Resources/views/pdf/`.

## Scope: Nursery to College
| Department | Grade levels | Enrolls per | Program | Grading periods | Scale |
|---|---|---|---|---|---|
| Preschool | Nursery, Kinder | school year (Full year term) | - | Q1-Q4 | percentage |
| Elementary | Grade 1-6 | school year | - | Q1-Q4 | percentage |
| Junior High | Grade 7-10 | school year | - | Q1-Q4 | percentage |
| Senior High | Grade 11-12 | semester | strand (required) | Q1-Q2 per semester | percentage |
| College | 1st-4th Year | semester / summer | degree program (required) | Prelim, Midterm, Final | 1.00-5.00 |

## Data
- **school_years** (one is current), **terms** (full_year, first_semester, second_semester, summer; enrollment_open flag). A new school year automatically gets all four terms.
- **grade_levels**: seeded Nursery to College 4th year (`GradeLevelSeeder`)
- **programs**: SHS strands and college degree programs
- **subjects**: per department; units for college
- **curriculum_subjects**: grade level + term type + optional program → subject. Rows without a program are core subjects for every program.
- **sections**: per school year and grade level (optionally program), adviser, capacity
- **enrollments**: student + term (unique), grade level, program, section, status (enrolled / withdrawn / completed), soft deletes, audited
- **enrollment_subjects**: the student's load; final_grade, remark (passed / failed / INC / DRP), audited
- **grades**: one per enrollment subject per period; encoded_by, change_reason, audited

## Rules (EnrollmentService, GradingService)
- Only **active** students can enroll; one enrollment per student per term.
- The term must match the department (full year for Nursery to Grade 10, a semester or summer for SHS and College).
- SHS and College need a program from the same department.
- The section must be in the same school year and grade level (and program, if the section has one). Capacity is enforced with a row lock.
- On enrollment the subject load is copied from the curriculum. Subjects can be added later. A dropped subject stays on the record as **DRP**.
- **Grades**: percentage 60-100. College grades must be one of 1.00, 1.25 … 3.00, 5.00.
- **Final grade** = average of all periods, computed once every period has a grade. Percentage finals are rounded to a whole number; passing is 75. College finals are rounded to the nearest step of the point scale, ties going to the better grade; anything worse than 3.00 becomes 5.00 (failed).
- **Changing a recorded grade requires a reason.** The old value, new value, reason and user go to the audit log.
- **INC** clears the final grade until it is resolved.

## Decisions to confirm with the school
- Grading scale and periods are defaults (DepEd-style percentage for basic ed, 1.0-5.0 for college). Change them in `config/grading.php`.
- Preschool uses percentage grades for now. If the school uses descriptive ratings (e.g. B / D / C), that needs its own scale.
- Section advisers are free text until the HR module has employees.
- Teachers can encode any section. Restricting them to their own classes needs teacher loads (HR module).

## Permissions
`registrar.view`, `registrar.setup`, `registrar.enroll`, `registrar.grades`.
Roles: registrar = all (plus students.*); teacher = view + grades; cashier, accountant = view.

## Screens
- **Registrar → Enrollments**: list (filter by school year, term, grade level, status), enroll form (student search, term, grade level, strand/program, section with seats left), enrollment record (subjects & grades table, add/drop subject, mark INC, change section, withdraw)
- **Registrar → Sections & class lists**: sections with headcount/capacity; class list (boys first, then alphabetical)
- **Registrar → Encode grades**: pick term, section, subject and period, then type grades for the whole class and save
- **Registrar setup**: School years (+ terms, set current), Grade levels & curriculum, Programs & strands, Subjects
- **Student profile**: Enrollment history tab with an Enroll button; the student list has a grade level filter for the current school year

## Documents (part 2)
| Document | Where | Who | Logged |
|---|---|---|---|
| Report card (basic ed / SHS), grade slip (college) | Enrollment → Print; Section → Print report cards (whole class, one per page) | registrar.grades or registrar.documents | no |
| Transcript of Records (college) / Learner's Permanent Academic Record (basic ed) | Student → Print | registrar.documents | yes |
| Certificate of Enrollment | Enrollment → Print (current enrollments only) | registrar.documents | yes |
| Certificate of Good Moral Character | Student → Print | registrar.documents | yes |
| Class list (Excel) | Section → Export class list | registrar.view | no |

- Logged documents get a **control number** `TOR|COE|GMC-<year>-<id>` and a row in **Registrar → Issued documents** (purpose, issued by, date) with **Reprint**. The log can't be edited or deleted.
- PDFs open in a new tab at `/admin/documents/...` (login required). If the browser blocks the pop-up, use the "Open PDF" link in the notification.
- **Report card**: grades per period, final grade, remarks, general average (whole number, DepEd) with descriptor and the descriptor table. Shows no average until every subject has a final grade.
- **Transcript**: every enrollment term by term. College terms show units, term GWA, total units earned (passed subjects) and overall GWA (unit-weighted; INC/DRP and ungraded subjects excluded). Ends with "Nothing follows".
- School name, address, contact, DepEd school ID, registrar and principal names, and paper size come from `.env` (`SCHOOL_*`). The logo is `public/images/school-logo.png` when that file exists.
- Certificate wording is standard boilerplate; edit the Blade templates to match the school's official wording.

## Not done yet
- Official DepEd forms (SF1, SF9, SF10) in their exact layouts; the current ones are SF-style.
- Signatory names come from `.env`; per-department signatories (e.g. college dean vs. basic ed principal) need settings.
- Honors (with honors / with high honors) on report cards.
