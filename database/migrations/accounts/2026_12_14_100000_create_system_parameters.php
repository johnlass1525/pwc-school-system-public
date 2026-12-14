<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_parameters', function (Blueprint $table): void {
            $table->id();
            $table->string('screen')->unique();
            $table->json('settings');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['valid_from', 'valid_until']);
        });
        Schema::dropIfExists('system_parameters');
    }
};
