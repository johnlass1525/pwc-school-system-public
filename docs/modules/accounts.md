# Accounts module (user accounts)

Staff login accounts for the admin panel. Code: `app/Modules/Accounts/`, screen **System Administration → User Management → User Accounts**.

## Data
- **users**: username (login, unique), full name, email (optional, unique), password (hashed), **is_active**, **last_login_at**. Audited (password, remember token and last sign-in are never written to the audit log).
- Roles come from spatie/laravel-permission (`model_has_roles`); one account can have several roles.
- **employees.user_id** links an account to its HR employee record (one account per employee).

## Rules (AccountService)
- An account needs **a role or at least one page**; without either it can't sign in.
- Username: 3-50 letters, numbers, dashes or underscores. Password: at least 8 characters, typed twice.
- **Deactivate instead of delete**: deactivated accounts can't sign in, but stay so audit entries keep their names. Accounts can't be deleted.
- Only a **super admin** can give or remove the Super Admin role, or edit a super admin's account.
- You can't deactivate your own account or remove your own Super Admin role, and the **last active super admin** can't be deactivated or demoted.
- **Reset password**: an admin sets a new password and tells the user, who can change it on their profile. Logged as `password_reset` (without the password); "remember me" sessions are cleared.
- Role changes are logged (`sync` audit event with old and new roles).
- Successful sign-ins update "Last sign-in" and add a Login Activity entry. Successful admin panel page visits record the module and page name. Page visit entries contain neither query strings nor form contents.
- Login Activity retains page visits for 90 days and successful sign-ins for 12 calendar months. Cleanup runs after the first successful login each day in the application time zone. Grade, payment, and permission audits are retained. Administrators can also run `php artisan pwc:prune-login-activity` manually.

## Page access (per user)
The **Module access** section of the account form groups assignable pages by menu and submodule. Its catalog in `app/Modules/Accounts/Support/PageAccess.php` includes Enrollment reports and statistics, Fees and Assessment, HR and Edtr screens, and the System Administration Profile. Shared shortcuts use the permission for their destination. Assessment is listed twice: under Fees & Assessment (`fees.assessment`) and under Enrollment - Advising & Scheduling (`fees.advising_assessment`, 2026-12-18); each controls its own menu entry and either opens the page. Dashboard, personal account settings, and personal Login Activity are available to all signed-in staff.
- A ticked page is **fully usable**. The user gets the permissions that page needs. Enrollments gives `registrar.view` and `registrar.enroll`, Class programs and Sections give `registrar.setup`, and Personal Data gives `hr.manage`, including access to pay and IDs. Unticking a page removes its permissions. Leave has separate entries for filing your own applications and approving applications.
- Assign the **Teacher** role to allow the Faculty Portal. Everyone signs in on the one sign-in page (2026-12-18); an account with only the Teacher role (and Employee) and no page of its own lands on the Faculty Portal, others on Administration. In Administration, anyone who may use the Faculty Portal also sees a **Faculty** module with the same pages (`/admin/workspace`). They open inside Administration, so the other modules stay in the sidebar; the grade sheet prints from either place. Link the teacher's employee record in User Accounts so their Registrar class assignments appear in the Faculty Portal. It has its own sign-in session and shows only the teacher's assigned classes and their students. Administration and the Faculty Portal **share a sign-in** (user request 2026-12-11): someone signed in on one of them who may also use the other (active, with a role / the Teacher role) is signed in there without the form when they open its tab (`App\Filament\Auth\Login::signInFromOtherPortal`). Signing out of one keeps the other signed in.
- **Teacher role in Administration** (user decision 2026-12-16): the role opens no **Admission**, **Enrollment**,
  **Registrar** or **Curriculum** pages (any sub-group, e.g. Registrar - Grades, Enrollment - Faculty); it keeps only
  self-service: its own leave, My Payslips and My Supply Requests (`RolesAndPermissionsSeeder::ROLE_PAGES_EXCEPT`,
  `PageAccess::withoutModules`; migrations `2026_12_31_570300_limit_teacher_admin_pages` and
  `2026_12_31_570400_add_employee_role` removed them from the live role).
- **Cashier role** (user decision 2026-12-17): no **Admission**, **Enrollment**, **Registrar**, **Curriculum** or
  **Payroll** pages (except My Payslips, below); it keeps Fees & Assessment, its own leave and supply requests (migration
  `2026_12_31_570600_limit_cashier_pages`). Pages ticked for a cashier directly still open.
- **Accountant role** (user decision 2026-12-17): no **Admission**, **Enrollment**, **Registrar** or **Curriculum**
  pages; it keeps Fees & Assessment, Fee maintenance, Accounting and Payroll.
- **Self-service for every role** (user decision 2026-12-17): every role but super admin opens **Application (file own
  leave)**, **Leave Summary** and **My Payslips** (`RolesAndPermissionsSeeder::SELF_SERVICE_PAGES`, given after every
  other role seeder; migration `2026_12_31_570700_self_service_for_every_role`), so cashiers have My Payslips too.
- **Every menu page is on the account form** (checked 2026-12-17 against the full sidebar): HR > Personnel's 201 File,
  Contact Info, Manage Team, Exit Interview / Separation, Upload Employee Picture and Salary/Benefits/Incentives Mgmt
  are pages of their own (`hr.personnel.<screen>`, `Personnel::SCREEN_PAGES`; they also need the employee records and,
  for editing screens, sensitive data), and Procurement > Purchase Approvals is `procurement.purchase_approvals` (for
  accounting / procurement approvers; unit heads see their team's requests without it). Migration
  `2026_12_31_570800_register_personnel_screens_and_purchase_approvals` gave them to whoever opened them before.
  Checkbox labels use the sidebar names (e.g. "New Class Program/Sections (class programs)", "Re-print OR / Cancel OR /
  Check Payment Mgmt / Credit Card/E-Pay Mgmt"). Only Dashboard and Login Activity aren't listed: every signed-in
  staff member has them. The period summaries of Inventory / Warehouse / Procurement Reports follow their source
  reports, and the DTR-format attendance reports follow View / Print DTR.
- **Pages grouped as on the sidebar** (2026-12-18): each page's checkbox sits under the module the sidebar shows it in,
  e.g. Advise a student, Sections, New Class Program/Sections, Subjects Faculty Can Teach and Change of Subjects under
  **Enrollment**; Curriculum and Registrar setup under **Registrar**; Fee maintenance and Modifications under **Fees &
  Assessment**; Adjust Time-in / Time-out under **Edtr**. A page shown in two sidebar places (e.g. Set System Dates,
  also under System Administration > Set Parameters) has one checkbox, under its main module. Only the grouping changed:
  page keys, roles and what each account opens are the same.
  The modules and their pages are listed in **sidebar order** (top to bottom): `PageOrder::KEYS`, taken from the
  sidebar; a page not listed there follows the page defined before it in `PageAccess::pages()`.
- **Roles and pages on the account form** (user decision 2026-12-17): a new account starts with the **Employee** role
  ticked. Ticking a role ticks every page it opens under Module access (marked "From role: ..."), so you see what the
  role includes; unticking a role unticks the pages only it opened. Untick any role page this user doesn't need: it is
  saved in `users.excluded_pages` and `PageAccess::allowsPage` refuses it for that user (not for super admins), while
  the role still gives it to everyone else. Ticked pages the roles don't open are given directly, as before. Each role
  lists the modules its pages are in, with how many pages. An account with only pages and no role still works.
- **Employee** role (added 2026-12-16): the same Administration pages as a teacher (own leave, My Payslips, My Supply
  Requests; permissions `hr.file_own_leave`, `payroll.own_payslips` and the warehouse self-service ones), but no
  Faculty Portal. For staff who only need self-service; link their employee record. The dashboard follows
  page access, so the student and enrollment figures, charts, recent enrollments and their shortcuts don't show.
  Pages ticked for a user directly still open.
- Leave approval and rejection also require a linked active employee in the HRD Clerk, HRD Administrative Assistant, or HRD Director position. Evaluation and questionnaires require the assigned page and the HR officer role or a linked active employee in one of those HRD positions.
- An account may have only pages (no role), only roles, or both. A **role** opens every page of its modules (RolesAndPermissionsSeeder::ROLE_PAGES) with the role's own abilities; pages given directly add to that, and the form shows "Also opened by role: …" for pages a role already opens.
- Caveat: abilities are per module, not per page. A user with a role that opens e.g. Curricula (view only) who is also given Class programs (which gives registrar.setup) can then edit curricula too. For strict page-only access, give pages without a role.
- **Super Admin ignores page access** (sees everything).
- Only a super admin can give the User accounts page. Account managers can't edit their own account.
- Changes are audited (`sync` on permissions).
- Sidebar items and URLs of pages the user doesn't have are hidden / return 403. The dashboard is open to everyone who can sign in.

## Permissions
`accounts.manage` (+ page `accounts.users`): open User accounts, create/edit accounts, reset passwords, deactivate. No role has it by default; super admins always can. To let e.g. the HR officer manage accounts, give their account or role this permission.

## Screens
- **System Administration → User Management → User Accounts** lists username, name, email, roles, employee number, active status, and last sign-in. It supports creating and editing accounts, password resets, activation, and deactivation.
- **Profile** lets staff with Profile access and HR management permission create or edit a basic personnel record. Search by employee ID or name to open an existing record in the Profile editor. New records use the Personal Data ID rules. Create staff sign-in accounts through User Accounts.
- **Login Activity** shows sign-ins, page visits, and existing audit records with the affected record and names of changed fields. Staff can also open their own activity from the user menu. The **From date** and **To date** filters include both selected days and can be combined with **Activity type**. Each date can be used on its own. Super admins can also filter by staff account. **Print activity** opens a compact landscape report with all matching entries for the selected account using the applied filters. Staff can print their own activity. The user's own account details are accessible from the user menu.
- **Assign RFID to Login ID** and **Fingerprint Enrollment** under User Management open the same enrollment pages as HR → Personnel. Each link uses its corresponding RFID or fingerprint page permission.
- **Fingerprint Bypass** under User Management requires its own Module access permission. It lets authorized staff enable or remove RFID-only attendance for a selected employee or student assistant.
- **Student Password** lets authorized staff look up a student's login ID, password status, and retry count. Staff can reset the login ID to the student number, issue a six-digit temporary password, or clear the retry count. Password status shows the current temporary password and the page keeps the selected student when reloaded. **Allow username and password setup** pauses or resumes setup when both credentials are the student ID. An older default account gets a private setup link when first enabled. Registrars have access by default.
- **Parent Accounts** lets authorized staff register a parent or guardian with contact details, an optional RFID reference, and a temporary username and password. Search for active students by name or ID and choose the relationship for each. The temporary credentials appear after saving so staff can share them directly. Staff can update contact details, add students, reset credentials, and revoke access. Temporary credentials lock after five failed sign-in attempts and a reset clears the lock. Access to the page can be delegated in **Module access**.
- **Set System Color Scheme** under Set Parameters saves the system name, logo, and primary and accent colors in a shared settings record. Super admins can open this page or assign it through Module access. Saves are audited.
- **Set Parameters** opens school dates and branding. **Grade Sheet Setting** and **Message System** open the Registrar's grading and message pages and use the corresponding permissions. The new settings require their individual page access and `accounts.parameters`.
- **Set Birthday Message** shows a personalized birthday greeting on staff and student portal home screens. Use `{name}` to insert the recipient's name. **eSecurity** controls attendance taps for employees and student assistants separately.
- **Lock Curriculum** protects selected curricula and their subject lists. **Lock Fees** protects fee definitions for selected school years. Locked records stay available for regular school operations.
- **User Account Validity** sets optional inclusive dates for staff sign-ins. This page manages other staff accounts. Super admins use the existing account activation controls.
- **System Setting** edits official school contact details, DepEd school ID, and default document signatories. **Other System Setting** edits the default paper size and contact hours per unit. **Set Enrollment-advising Rules** controls block section and class schedule requirements for Senior High and College.
- **Manage Module/Submodule Links** changes which modules and dropdowns appear in the Administration sidebar. Account page permissions still govern access. The Set Parameters controls remain reachable to authorized administrators.
- **Override Parameters** links to room capacity, prerequisite exceptions, and student load. **Min. Subject Capacity** sets a planning minimum for scheduled classes. **Student Overload Detail** shows load approval history. **Student Repeater** identifies retakes and records manual repeat designations. Each page uses its own access permission in Module access.
- **Application Fix** has three read-only checks by school year and semester. **Room Info Not Found** lists classes with unassigned, missing or archived rooms. **Check Class Program Error** flags invalid or duplicate schedules and section or instructor conflicts. **Check Room Assignment Error** flags unavailable rooms and overlapping class assignments when room conflict checking is enabled. Each check has a separate Module access permission. Staff with access to scheduling can open the corresponding maintenance page.
- **System Tracking** has two separately permissioned, read-only audit reports. **Final Grade Modification** shows changes to final subject grades, including grades cleared or completed from INC, with previous and updated grades, the student, subject, semester, date, and actor. It supports student and subject search and school year, semester, and date filters. **Account Access Changes** shows staff role and permission additions and removals, activation changes, and changes to account validity. It supports account search and a date range.
- New accounts use the linked HR employee's name or the username if no employee is linked. The User Accounts list shows the current name of the linked HR employee, including when an administrator changes the employee on an existing account. The form includes username, email, HR employee record, password and confirmation on creation, roles, and account activation on edit.

## Also
- `php artisan pwc:create-user` still creates accounts from the command line (e.g. the first admin).
