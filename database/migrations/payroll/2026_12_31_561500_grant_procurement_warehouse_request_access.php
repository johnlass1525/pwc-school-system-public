<?php

use Database\Seeders\WarehousePermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => app(WarehousePermissionsSeeder::class)->run());
    }

    public function down(): void
    {
        // Preserve page grants made by administrators.
    }
};
