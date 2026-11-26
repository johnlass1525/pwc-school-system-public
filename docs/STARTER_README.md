# PWC School System

Laravel + Filament + MySQL. See CLAUDE.md for conventions and docs/modules/ for module specs.

## First-time setup (Windows)
1. Install **Laragon** (includes PHP, MySQL, Composer): https://laragon.org
2. Install **Node.js LTS**.
3. Open Laragon's terminal and create the Laravel app:
   composer create-project laravel/laravel pwc-school-system
4. Copy everything from this starter (CLAUDE.md, docs/, app/Modules/, database/migrations/*, tests/Feature/*) into that new pwc-school-system folder.
5. In pwc-school-system:
   composer require filament/filament spatie/laravel-permission barryvdh/laravel-dompdf maatwebsite/excel
   php artisan filament:install --panels
6. Create a MySQL database "pwc_school_system", set DB_* in .env, then:
   php artisan migrate
   php artisan make:filament-user
7. Open http://pwc-school-system.test/admin (Laragon) or run php artisan serve.
