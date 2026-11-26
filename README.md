# PWC School System

Laravel 13 + Filament 5 + MySQL. See `CLAUDE.md` for conventions and `docs/modules/` for module specs.

| Module | Status |
|---|---|
| Students | built (profiles, guardians, student numbers, roles, audit log) |
| Registrar | next |
| HR, Payroll, Accounting | not started |

## Running it on this PC
PHP 8.5 lives in `C:\server\php` (the XAMPP PHP 8.2 on PATH is too old). In PowerShell:

```powershell
$env:Path = "C:\server\php;" + $env:Path
```

1. Create a MySQL/MariaDB database `pwc_school_system` and put the user/password in `.env` (`DB_USERNAME`, `DB_PASSWORD`).
2. `php artisan migrate --seed` (creates roles; in `APP_ENV=local` also a demo admin and 25 demo students, see `database/seeders/DatabaseSeeder.php`)
3. `php artisan storage:link` (student photos)
4. `php artisan serve`, then open http://127.0.0.1:8000/admin

For real users: `php artisan make:filament-user`, then give them a role (super_admin, registrar, cashier, accountant, hr_officer, payroll_officer).

## Tests
Tests run on in-memory SQLite. `pdo_sqlite` is not enabled in `C:\server\php\php.ini`. Either uncomment `extension=pdo_sqlite` there (then `php artisan test` works), or run phpunit directly with the extension loaded:

```powershell
php -d extension=pdo_sqlite vendor/bin/phpunit
```
