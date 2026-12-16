<?php

use Database\Seeders\ProcurementPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => app(ProcurementPermissionsSeeder::class)->run());
    }

    public function down(): void
    {
        // Preserve any Accounting approval grants assigned by administrators.
    }
};
