<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('asset_tag', 50)->unique();
            $table->string('name', 150);
            $table->string('category', 100);
            $table->string('serial_number', 100)->nullable();
            $table->date('acquired_on')->nullable();
            $table->decimal('acquisition_cost', 12, 2)->nullable();
            $table->string('status', 20)->default('available');
            $table->string('condition', 20)->nullable();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('custodian_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_inventory_items', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->string('category', 100);
            $table->string('unit', 30);
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payroll_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained('payroll_inventory_items')->restrictOnDelete();
            $table->string('type', 20);
            $table->date('moved_on');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('balance_after');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('moved_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_stock_movements');
        Schema::dropIfExists('payroll_inventory_items');
        Schema::dropIfExists('payroll_assets');
    }
};
