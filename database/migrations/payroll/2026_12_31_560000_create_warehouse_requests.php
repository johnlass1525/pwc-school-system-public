<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payroll_inventory_items', 'reserved')) {
            Schema::table('payroll_inventory_items', function (Blueprint $table): void {
                $table->unsignedInteger('reserved')->default(0);
            });
        }

        if (! Schema::hasTable('warehouse_requests')) {
            Schema::create('warehouse_requests', function (Blueprint $table): void {
                $table->id();
                $table->string('type', 20);
                $table->string('status', 20)->default('pending');
                $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('department_request_id')->nullable()->constrained('warehouse_requests')->restrictOnDelete();
                $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('purpose')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('completed_at')->nullable();
                $table->string('completion_reference', 100)->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();
                $table->index(['type', 'status']);
            });
        }

        if (! Schema::hasTable('warehouse_request_lines')) {
            Schema::create('warehouse_request_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('warehouse_request_id')->constrained()->restrictOnDelete();
                $table->foreignId('inventory_item_id')->constrained('payroll_inventory_items')->restrictOnDelete();
                $table->unsignedInteger('quantity');
                $table->string('unit', 30);
                $table->timestamps();
            });
        }

        if (! Schema::hasIndex('warehouse_request_lines', ['warehouse_request_id', 'inventory_item_id'], 'unique')) {
            Schema::table('warehouse_request_lines', function (Blueprint $table): void {
                $table->unique(['warehouse_request_id', 'inventory_item_id'], 'warehouse_request_item_unique');
            });
        }

        if (! Schema::hasColumn('payroll_stock_movements', 'warehouse_request_line_id')) {
            Schema::table('payroll_stock_movements', function (Blueprint $table): void {
                $table->foreignId('warehouse_request_line_id')->nullable()->unique()->constrained()->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('payroll_stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('warehouse_request_line_id');
        });
        Schema::dropIfExists('warehouse_request_lines');
        Schema::dropIfExists('warehouse_requests');
        Schema::table('payroll_inventory_items', function (Blueprint $table): void {
            $table->dropColumn('reserved');
        });
    }
};
