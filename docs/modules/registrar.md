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
- **Choosing a term in forms**: always two dropdowns, **School year** (defaults to the current one) and **Semester**, never one "2026-2027 1st Semester" list. Use `App\Support\Forms\YearSemesterPicker` (terms or a student's enrollments); list filters use its school year + semester filters.
- **grade_levels**: seeded Pre-Nursery (code PN, added 2026-12-01), Nursery to College 5th year (`GradeLevelSeeder`)
- **programs**: SHS strands and college degree programs. Senior High offers only **Academics** and **Tech Pro** (Grade 11 and 12, private or public; decided 2026-12-01). All other Senior High programs were removed (soft-deleted): ABM and the course listing's seamless courses were unused; STEM's 7 students, their enrollments, section and curriculum were moved to Academics first (2026-12-01, audit tag `stem-to-academics`). The new strands need their curricula before students can be enrolled.
  - **Curricula from the old system** (`CurriculumImportService`): a printed curriculum is kept as CSV in `database/data/curricula` (year, term, code, title, lec/lab hours and units, prerequisites) and loaded per course and class; subjects without units get the curriculum's hours and units, prerequisites keep the printed order, GE elective slots get their options. Loaded 2026-12-02: **BSHM 2020-2021** Regular (course BSHM, `BSHM-2020`, 1st-4th year) and Evening (course BSHM - EP, `BSHM - EP-EVE-2020`, 1st-5th year), 60 subjects / 176 units each (`BshmCurricula20202021Seeder`).
  - **Senior High curriculum class** (2026-12-02): Senior High curricula are **Private** or **Public** (code part `-PUB`, e.g. TECH PRO-PUB-2026), not Regular / Evening; college keeps Regular / Evening. On the student form a Senior High student's curriculum follows their **Last school** (Private / Public); the Regular / Evening choice shows only for college courses that have Evening curricula.
  - **Course listing** (2026-12-01): the old system's 123 courses (E:\COURSES.pdf) are in `database/data/courses-2026-12-01.csv` and loaded by `CourseListSeeder`, with **major, classification** (Baccalaureate, Diploma, Vocational, TVET, CPCD, Associate), **college offering** (College, Senior High School, TVET, Lithan) and **class** (Regular / Evening; weekend programs count as Evening). Codes can be up to 60 characters. College, TVET and Lithan courses are College programs; the 19 Senior High seamless courses are not added. "BFA ID" is listed twice: "BFA ID (INDUSTRIAL)" and "BFA ID (INTERIOR)". BSEd (not on the list) is kept. Tuition is matched by code and major (`TuitionFees20262027Seeder::rateFor`); TVET courses and DP-DAA / DP-FD / DP-HRT / DP-PA are not on the tuition list and get the College default (791.03 per unit).
- **subjects**: per department; code, title, **subject group** (e.g. Basic ITE Core Courses, General Education Courses, PE, NSTP), **lecture/lab hours** and **lecture/lab units**. `units` = lec + lab units (used for GWA, units earned, transcripts). Hours are pre-filled from units (`config/curriculum.php`: 18 hours per unit). Also **category** (Lecture, Lec./Lab., or the hands-on category laboratory fees are tied to in the old system, e.g. "PE 1", "Capstone Project") and **min / max students per class**.
  - **College subject listing** (2026-12-01): the old system's listing (E:\LIST SUBJECTS.pdf, 2,453 rows) is in `database/data/college-subject-listing-2026-12-01.csv` and loaded by `CollegeSubjectListSeeder`: codes already here get the listing's title, group, category and class size (units kept); new codes are added as College subjects with **0 units** (the listing has none; set lec/lab units on the Subjects page or in the curriculum builder). Codes match ignoring case and extra spaces, but not all spaces ("BACC 108" Thesis 1 ≠ "BACC108" Feasibility Study). GEHU 212A is listed twice; the first title is kept. Subjects not on the listing (basic ed and the sample GE1, GE4, EDUC101, PE1, GEEL 001A/002A, GEPE 003) were left unchanged.
- **curricula** (Senior High strands and College programs): identified by **course + major + class (Regular / Evening) + curriculum year (from-to)**, e.g. BSIT · Regular · 2021-2022. Regular runs to 4th year, Evening to 5th year (grade level 5th Year College); code and name are filled automatically (BSIT-2021, "BSIT Curriculum 2021-2022"); one curriculum per course/major/year. Also: CHED/DepEd reference (e.g. CMO No. 75 s. 2017), open-to-new-students flag. Audited.
- **Load type (Senior High / College)**: on the enroll form choose **Block section**, so all curriculum subjects of the year level and semester are enrolled (prerequisite-blocked ones are left out and listed), or **Irregular**, which lists this semester's subjects from every year level of the student's curriculum minus those already passed, pre-ticks the student's own year level, greys out subjects whose prerequisites aren't passed, and shows the units total against the **maximum load** (the units of the curriculum's block for that year level and semester, `EnrollmentService::maxLoad`). An irregular load over the maximum is refused; an overload is approved after enrolling on Override student load, then added with Add subjects. Stored as `enrollments.load_type`; shown on the enrollment record and list (with a filter). Extra subjects are added afterwards with **Add subject** on the enrollment, which opens Registrar → Add subjects for that enrollment (maximum units, schedule conflicts and prerequisites are checked there).
  A **Block section** load must name its section (user decision 2026-11-27), because the section's class program gives the
  schedules and rooms on the Certification of Registration; "Change section" can't clear it either.
  Setting: `config('curriculum.block_requires_section')` (env `REGISTRAR_BLOCK_REQUIRES_SECTION`, off in phpunit.xml).
- **Terms within a semester (college only)**: each college 1st/2nd semester is split into a **1st Term** and **2nd Term**; `curriculum_subjects.term` says which half a subject runs in (empty = whole semester; summer is one block). Enrollment copies it to `enrollment_subjects.term`; Add subject defaults to the curriculum's term; **Set term** moves a subject (audited). Shown in the builder (Term field, column, filter), on the enrollment, the grade slip and the prospectus (TERM column only when terms are set). Encode grades has a Term selector to list one term's subjects. Students still enroll once per semester.
- **curriculum_subject_options**: for an elective slot (e.g. GEEL 001A "GE Elective 1"), the subjects a student may take in its place. Passing an option counts as passing the slot (checklist, prerequisites). On an enrollment, **Choose elective** swaps the slot for the chosen option (before grades are encoded). The prospectus prints them as the ":ELECTIVE SUBJECT LIST:".
- **curriculum_subject_prerequisites**: subjects that must be passed before a curriculum subject (only subjects from earlier terms of the same curriculum).
- **enrollment_subjects.prerequisite_override**: reason a subject was loaded although its prerequisite wasn't passed.
- **curriculum_subjects**: a subject at a year level + semester. With `curriculum_id`: part of a SHS/College curriculum. Without: the subject list of a Nursery to Grade 10 grade level.
- **students.program_id / students.curriculum_id**: the course/strand and the curriculum version the student follows (the curriculum decides the course).
- **sections**: per school year and grade level (optionally program), adviser, capacity
- **enrollments**: student + term (unique), grade level, program, curriculum used, section, status (enrolled / withdrawn / completed), soft deletes, audited
- **enrollment_subjects**: the student's load; final_grade, remark (passed / failed / INC / DRP), audited
- **grades**: one per enrollment subject per period; encoded_by, change_reason, audited
- **rooms** (room inventory, laid out like the school's old room list): location = **building + floor**, **room #** (unique per building, e.g. BG 102 exists in two buildings), description, **type of room** (Classroom, AVR & Lecture Room, Laboratory, Computer Laboratory, Library, Gymnasium / Court, Office, Room, Other), **last inspection date**, **status / remarks**, **for subject assignment** (can be picked on class schedules), **check room conflict** (off = several classes may share it, e.g. a court), **capacity** regular / irregular / total (total defaults to regular + irregular and can't be less), available flag, soft deletes. Choosing Office or Other turns off subject assignment and conflict checks by default.
- **class_schedules** (the class program): term + section + subject + Lec or Lab component, college 1st/2nd Term (optional), days (M, T, W, TH, F, SAT, S), time from/to, room (optional), instructor (HR employee, optional), offering type (regular / petitioned / tutorial / special class), requested-subject flag, curriculum used; soft deletes, audited

## Rules (EnrollmentService, GradingService)
- Only **active** students can enroll; one enrollment per student per term.
- The term must match the department (full year for Nursery to Grade 10, a semester or summer for SHS and College).
- SHS and College need a program from the same department.
- The section must be in the same school year and grade level (and program, if the section has one). Capacity is enforced with a row lock.
- On enrollment the subject load is copied from the curriculum. Subjects can be added later. A dropped subject stays on the record as **DRP**.
  - Nursery to Grade 10: the grade level's subject list.
  - Senior High / College: the curriculum's subjects for that year level and semester. The curriculum used is, in order: the one picked on the enroll form, the student's own curriculum (same program), or the program's newest curriculum that is open to new students. Enrolling in a different program (shifting) updates the student's course and curriculum (audited).
- **Prerequisites**: met only by a **Passed** grade (failed, INC, dropped or still in progress don't count). On enrollment, subjects with unmet prerequisites are **left out** of the load and listed in the confirmation. **Add subjects** (opened from the enrollment's Add subject button) asks for an override reason (e.g. credited from previous school, petition) when a prerequisite is unmet; the reason is kept on the subject and audited. Removing a subject from a curriculum also removes it as a prerequisite there; **Duplicate** copies prerequisites.
- **Curriculum checklist** (Students → student → Curriculum checklist, also printable): every subject of the student's curriculum by year and semester with grade, term taken and status (Passed / Enrolled / INC / Failed / Not taken; best of all attempts, retakes counted), prerequisites still missing, units earned vs. required, and subjects taken outside the curriculum. For advising; not an official record, so it isn't logged.
- **Curriculum versions**: when CHED/DepEd issues a new curriculum, open the current one and use **Duplicate as new curriculum**, then change the subjects. Turn off "Open to new students" on the old one; students already on it keep it until they finish.
- **Grades**: percentage 60-100. College grades must be one of 1.00, 1.25 … 3.00, 5.00.
- **Final grade** = average of all periods, computed once every period has a grade. Percentage finals are rounded to a whole number; passing is 75. College finals are rounded to the nearest step of the point scale, ties going to the better grade; anything worse than 3.00 becomes 5.00 (failed).
- **Changing a recorded grade requires a reason.** The old value, new value, reason and user go to the audit log.
- **INC** clears the final grade until it is resolved.
- **Class schedules (ClassScheduleService)**: at least one day; time to must be later than time from; the section must be in the term's school year. Rejected when, in the same term and on a shared day with overlapping time: the **section** already has a class, the **room** is in use, or the **instructor** already teaches. Back-to-back times don't clash, and a 1st Term and a 2nd Term subject may use the same slot.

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
- **Registrar → Encode grades**: first choose the level, **College**, **Senior High School** or **Pre-Nursery to Grade 10** (also opens from `?level=college|senior_high|basic`). The level sets the terms offered (semesters for College and Senior High, the full school year for Pre-Nursery to Grade 10), defaults to its open term of the current year, and lists only that level's sections; changing it starts over. Then pick term, section, subject and period, type grades for the whole class and save
- **Registrar → Class programs** (like the old system's section/schedule screen): pick Course, Curriculum year, Year, and the semester ("Class program for school year"), plus Term for college; pick a section or type a new section name (created on Add); pick the subject from that curriculum year/semester (or any subject when **Is requested subject?** is on), Lec or Lab, offering type; tick days, set Time from/to, Room no. and Instructor (optional); **Add schedule**. The table below shows the section's class program (edit / delete). Needs registrar.setup to add; registrar.view to look.
- **Registrar → Drop / withdraw subjects** (Change of subjects: drop / withdraw, like the old system): enter the student ID and pick the school year / term. Shows student name, course / major (with "EVENING PROGRAM"), year level, section, load, **maximum units the student can take** (the curriculum block load for the year level and semester) and **total student load**. Table of subjects enrolled (code, title, lec / lab / total units, section, room #, schedule, status). Tick subjects and **Drop / withdraw selected** with the reason; options:
  - **Remark in TOR / grade sheet**: *Do not record grade* (dropped, left off the TOR, report card and grade sheet), *DRP*, or *W* (withdrawn). Per row, **W grade** withdraws one subject.
  - **Drop reason is due to error in enrollment**: the subject is taken off the enrollment completely (only if it has no grades).
  - **Show the dropped subjects** lists them too, with **Restore**. **Date approved** is recorded.
- **Registrar → Add subjects** (Change of subjects: add, also "subjects from other course"): same student / term picker and student details, **list of subjects advised already**, then **Subject to take**: from the student's own curriculum (default), from **another course program / curriculum**, or **Show all subjects** of the department; pick the **section** among those with a class schedule for that subject this semester (shows days / time / room). Checks: **schedule conflict** with the student's other classes (blocked), **prerequisites** (override reason), **maximum units** (blocked: the overload must be approved first on Override student load; the page links there). Reason and date approved are required. A dropped subject can be taken back the same way. The page lists the **change of subjects history** (added / dropped / withdrawn / removed / restored, reason, date approved, by whom).
  - Data: `enrollment_subjects.section_id` (section when it isn't the student's own; the enrollment's subjects table shows that section's schedule), `dropped_on`, `drop_reason`, `hide_on_records`; remark **W** (withdrawn) next to DRP; `subject_changes` log. Needs registrar.enroll.
- **Registrar → Override student load** (like the old system's override page): pick the student and school year / term; shows name, course / major, year level, status (regular / irregular) and the **total maximum units allowed in this term**. Enter the **new total maximum units**, **approval no.**, **approved by** and **approval date**, then **Overload**. **Back to curriculum maximum** removes the override. The maximum can't be set below the units the student already carries. Each change is listed in the **overload history** (from / to, approval details, who entered it).
  - Maximum units = the approved override for that enrollment (`enrollments.max_units`), else the curriculum block load for the year level and semester. Log: `load_overrides`. Needs registrar.enroll.
- **Registrar → Subjects faculty can teach** (like the old system's faculty page): search a faculty member by employee ID or name, optionally pick the school year / semester. Shows employee name, college / department, employment type (position) and status; the **list of subjects they can teach** (subject group, code, title) with **maximum load units**; **Update list** (registrar.setup) to change both; **Print** (PDF). With a semester: **list of subjects currently handled** (code, title, lec/lab units, Lec/Lab part, section, term, schedule, room) and the **current load**; **Assign class** gives them a class of that semester that has no instructor yet (only subjects in their list), **Remove** takes it away (the class stays on the class program).
  - Rules (FacultyLoadService, checked whenever an instructor is set on a class, also on Class programs): once a faculty member has a list, they can only get subjects in it (no list yet = any subject); the load may not go over the maximum. Load = units of each subject + section + Lec/Lab part handled, counted once (Lec = lec units, Lab = lab units), so several meetings of the same class don't add up. Time conflicts are checked as before.
  - Data: `faculty_subjects` (employee + subject), `employees.max_load_units`. Changes are audited.
- **Enrollment record**: the Subjects & grades table shows each subject's schedule in the student's section (e.g. "Lab T-TH 1:00 PM - 4:00 PM · CL-1").
- **Registrar setup**: Rooms (columns: Location: Building, Floor · Room # · Last inspection · Description · Type of room · Status / remarks · For subject assignment · Check room conflict · Capacity: Reg., Irreg., Total; filters by building, type and the two flags); School years (+ terms, set current), Grade levels & subjects (Nursery to Grade 10), Programs & strands, **Curricula**, Subjects
- **Curricula → New curriculum**: Course, Major, Curriculum year from-to, reference; shows the course's existing curriculum years
- **Curricula → Build** (edit page): Year and Term selectors; subjects of that year/term with Order #, Sub code, Sub name, Sub group, Lec/Lab hour, Lec/Lab unit, Pre-requisite; Add subject (also creates a new subject on the spot), edit order inline, filter by subject code
- **Curricula → Prospectus** (view page): laid out like the printed prospectus: year → First Semester / Second Semester / SUMMER, hours and units lec/lab, pre-requisite, TOTAL row and TOTAL ACADEMIC UNIT(S) per term; **Print prospectus** (PDF); **Duplicate as new curriculum year**
- **Students → Register / Edit**: Course / strand and Curriculum (defaults to the newest open curriculum)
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

## Loaded curricula
- **BSIT Regular 2021-2022** (4 years, 60 subjects, 179 units): `php artisan db:seed --class=BsitRegularCurriculum2021Seeder`
- **BSIT Evening 2021-2022** (5 years, 60 subjects, 179 units): `php artisan db:seed --class=BsitEveningCurriculum2021Seeder`. As printed, 4th Year 1st Sem has ITPC 007 requiring ITPC 016 in the same semester, so a student taking both together needs a prerequisite override for ITPC 007.
- Both are safe to re-run. Subject groups were set from the code prefix; adjust under Subjects if needed.
- To add another course from its prospectus: copy one of these seeders (they extend `Database\Seeders\Curricula\CurriculumDataSeeder`) and replace the subject list.

## Not done yet
- No printable class schedule per section / student yet. Adding subjects doesn't check section capacity yet.
- Sections and enrollment don't yet distinguish Regular vs Evening sections (the curriculum does).
- Year-standing requirements (e.g. "3rd year standing"), co-requisites, and subject equivalencies between curricula (shiftees, transferee crediting).
- Official DepEd forms (SF1, SF9, SF10) in their exact layouts; the current ones are SF-style.
- Signatory names come from `.env`; per-department signatories (e.g. college dean vs. basic ed principal) need settings.
- Honors (with honors / with high honors) on report cards.
