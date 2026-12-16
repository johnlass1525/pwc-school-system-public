<?php

use Database\Seeders\SupplyReportPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => app(SupplyReportPermissionsSeeder::class)->run());
    }

    public function down(): void
    {
        // Keep report page grants made by administrators.
    }
};
