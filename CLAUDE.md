# PWC School System: Project Rules for Claude

App name: **PWC School System** (set APP_NAME="PWC School System" in .env; use it as the Filament panel brand name, page titles, and on printed documents such as payslips, receipts, report cards and transcripts).

## Stack
- **Backend:** Laravel (PHP 8.3+)
- **Admin UI:** Filament (Laravel admin panel), plus Livewire for custom screens
- **Database:** MySQL 8 (MariaDB is also fine)
- **Auth & roles:** Laravel Breeze/Filament auth + spatie/laravel-permission
- **PDF (payslips, transcripts, receipts):** barryvdh/laravel-dompdf
- **Excel import/export:** maatwebsite/excel

## Modules (build in this order)
1. **Students**: student profiles, guardians, enrollment status
2. **Registrar**: school years, semesters, courses/strands, sections, subjects, enrollment, grades, transcripts (TOR), certificates
3. **HR**: employees, departments, positions, contracts, leave, attendance
4. **Payroll**: salary structures, allowances, deductions (tax, SSS/PhilHealth/Pag-IBIG or local equivalents), payroll runs, payslips
5. **Accounting**: chart of accounts, student fees and assessments, payments/receipts, journal entries, reports

Students and Registrar come first because Accounting (fees) depends on enrollment, and Payroll depends on HR.

## Folder conventions
Each module lives in `app/Modules/<Module>/`:
```
app/Modules/<Module>/
  Models/
  Http/Controllers/
  Http/Requests/
  Services/        # business logic goes here, not in controllers
  Filament/        # Filament resources/pages for this module
  Policies/
database/migrations/<module>/   # migrations grouped per module
tests/Feature/<Module>/
docs/modules/<module>.md         # spec for the module; read before editing it
```

## Rules
- Read `docs/modules/<module>.md` before changing a module, and update it when the design changes.
- Money is stored as `decimal(12,2)`, never float.
- Every table has `created_at`, `updated_at`; important records use soft deletes.
- Sensitive actions (grade changes, payroll posting, payments) are written to an audit log.
- Write a feature test for each new workflow.
- Commit all changes made for each Codex task before reporting completion. Include the branch and commit hash in the handoff.
- Never commit `.env`.
