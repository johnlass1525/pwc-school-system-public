# HR Module

Status: **built**: employees (201 file), departments, positions, contracts, leave, attendance with time-clock import.
Code in `app/Modules/HR/`, migrations in `database/migrations/hr/`, tests in `tests/Feature/HR/`, rules in `config/hr.php`.

## Data
- **departments**, **positions** (optionally tied to a department)
- **employees**: employee_no `EMP-<hire year>-0001` (shared `number_sequences` counter), time-clock ID, optional login account (`user_id`), personal and contact details, department, position, employment status, date hired/separated. TIN, SSS, PhilHealth, Pag-IBIG and bank account no. are **encrypted** at rest and **excluded from the audit log**. Soft deletes, audited.
- **employment_contracts**: position, status, start/end, pay basis (monthly/daily/hourly), rate `decimal(12,2)`. The current contract is the latest one in force today; Payroll will read the rate from it. Audited.
- **leave_types**: code, name, annual credits (null = unlimited), paid flag. Seeded from `config/hr.php` (VL 15, SL 15, Maternity 105, Paternity 7, Solo Parent 7, LWOP unlimited).
- **leave_credits**: per-employee, per-year override of a type's credits (prorated, carried over, adjusted)
- **leave_requests**: dates, half day, days (working days), reason, status (pending/approved/rejected/cancelled), filed by, reviewed by/at, remarks. Audited.
- **attendance_logs**: one row per employee per day: time in/out, minutes late, minutes undertime, source (biometric/manual), remarks. Audited.

## Rules
- **Hiring** creates the employee and the first contract together.
- **New contract** (renewal, regularization, promotion, pay change) closes the earlier contract the day before it starts; it can't start on or before an existing contract. The employee's status and position follow the contract in force.
- **Separation** (resigned/terminated/retired) ends the contract on the last day and cancels pending leave after it.
- **Leave days** count working days only (`hr.schedule.workdays`, Mon-Fri by default). A half day is 0.5 and must be a single date. A request can't cross into the next year.
- **Balance** = credits (override or type default) − approved − pending. Filing beyond the balance is blocked; approval re-checks against approved leave. Overlapping pending/approved requests are blocked.
- **Approvers can't approve their own leave.**
- **Attendance**: late = minutes after `time_in + grace`; undertime = minutes before `time_out` (`config/hr.php`). One punch only → remarks "Missing time out".
- **Import**: CSV/Excel with a header row. ID column: Biometric ID / Employee No / AC-No / User ID / Enroll No; time: one Date/Time (or Timestamp) column, or separate Date and Time. First punch of the day = in, last = out; re-imports merge with existing biometric punches. **Days edited by hand are never overwritten.** Unknown IDs are listed after import (set the employee's Time clock ID).

## Permissions
`hr.view` (lists and 201 files without IDs/pay), `hr.manage` (hire, edit, contracts, pay, IDs, credits, setup), `hr.approve_leave`, `hr.attendance` (import/edit), `hr.file_own_leave` (staff linked to an employee record).
Roles: hr_officer = all HR; school_head = view + approve leave; payroll_officer = view + attendance; registrar, teacher, cashier, accountant = file own leave.

## Screens
- **HR → Employees**: list (active by default; filter by status and department), Hire employee (personal, contact, job, government IDs, first contract), 201 file (tabs: Profile, Job, Government IDs, Leave balances; plus Contracts, Leave, Leave credit adjustments and Attendance), Record separation
- **HR → Leave requests**: tabs Pending / Approved / All; File leave with a live balance and day count; Approve / Reject (with reason) / Cancel. Staff see only their own. Approvers get a pending badge in the menu.
- **HR → Attendance**: date range (this month by default), employee, late and source filters; Import time clock file; Add manually / edit (marks the day manual)
- **HR setup**: Departments, Positions, Leave types

## Not done yet
- Holidays and suspensions aren't excluded from leave days or attendance yet.
- One school-wide work schedule. Per-employee schedules (e.g. part-time faculty) aren't supported yet.
- Leave types aren't limited by sex (maternity/paternity show for everyone).
- Teacher class assignments (teaching loads) and linking section advisers to employees.
- Creating login accounts from the employee page; for now link an existing user.
