# PWC School System

Laravel 13 + Filament 5 + MySQL. See `CLAUDE.md` for conventions and `docs/modules/` for module specs.

| Module | Status |
|---|---|
| Students | built (profiles, guardians, student numbers, roles, audit log) |
| Registrar | built (setup, enrollment, grades, report cards, transcripts, certificates) |
| HR | built (201 file, contracts, leave, attendance import) |
| Payroll | next |
| Accounting | not started |

## Running it on this PC
PHP 8.5 lives in `C:\server\php` (the XAMPP PHP 8.2 on PATH is too old). In PowerShell:

```powershell
$env:Path = "C:\server\php;" + $env:Path
```

1. Create a MySQL/MariaDB database `pwc_school_system` and put the user/password in `.env` (`DB_USERNAME`, `DB_PASSWORD`).
2. `php artisan migrate --seed` (creates roles and grade levels Nursery to College; in `APP_ENV=local` also a demo admin, 25 demo students, a demo 2026-2027 school year with sections and enrollments, and 7 demo employees with two weeks of attendance, see `database/seeders/DatabaseSeeder.php`)
3. `php artisan storage:link` (student photos)
4. Fill in the `SCHOOL_*` lines in `.env` (address, registrar, principal) and put the school logo at `public/images/school-logo.png`; these print on report cards, transcripts and certificates.
5. `php artisan serve`, then open http://127.0.0.1:8000/admin

Staff sign in with a **username** and password. Create users with `php artisan pwc:create-user` (asks for username, name, optional email, role and password). Roles: super_admin, school_head, registrar, teacher, cashier, accountant, hr_officer, payroll_officer. Users change their own username and password under Profile (top-right menu). To let staff file their own leave, link their login on their employee record (HR → Employees → Edit → Login account).

## Tests
Tests run on in-memory SQLite. `pdo_sqlite` is not enabled in `C:\server\php\php.ini`. Either uncomment `extension=pdo_sqlite` there (then `php artisan test` works), or run phpunit directly with the extension loaded:

```powershell
php -d extension=pdo_sqlite vendor/bin/phpunit
```
