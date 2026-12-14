<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('audit.drivers.database.connection'))
            ->table(config('audit.drivers.database.table'), function (Blueprint $table): void {
                $table->index(['event', 'created_at']);
            });
    }

    public function down(): void
    {
        Schema::connection(config('audit.drivers.database.connection'))
            ->table(config('audit.drivers.database.table'), function (Blueprint $table): void {
                $table->dropIndex(['event', 'created_at']);
            });
    }
};
