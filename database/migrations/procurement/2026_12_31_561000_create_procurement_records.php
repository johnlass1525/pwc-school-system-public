<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->string('contact_name', 150)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('procurement_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_request_id')->unique('proc_order_requisition_unique')->constrained('warehouse_requests')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('procurement_suppliers')->restrictOnDelete();
            $table->string('supplier_name', 150);
            $table->text('supplier_address')->nullable();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('ordered_on');
            $table->date('expected_on')->nullable();
            $table->string('quotation_reference', 100)->nullable();
            $table->text('terms')->nullable();
            $table->string('status', 20);
            $table->decimal('total', 12, 2);
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'ordered_on']);
        });

        Schema::create('procurement_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('procurement_orders')->restrictOnDelete();
            $table->foreignId('warehouse_request_line_id')->unique('proc_order_line_req_unique')->constrained()->restrictOnDelete();
            $table->string('item_name', 150);
            $table->string('item_code', 50);
            $table->string('unit', 30);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('total', 12, 2);
            $table->unsignedInteger('received_quantity')->default(0);
            $table->timestamps();
        });

        Schema::create('procurement_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('procurement_orders')->restrictOnDelete();
            $table->string('reference', 100);
            $table->date('delivered_on');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['purchase_order_id', 'reference'], 'proc_delivery_reference_unique');
        });

        Schema::create('procurement_delivery_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_delivery_id')->constrained('procurement_deliveries')->restrictOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained('procurement_order_lines')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['purchase_delivery_id', 'purchase_order_line_id'], 'proc_delivery_order_line_unique');
        });

        Schema::table('payroll_stock_movements', function (Blueprint $table): void {
            $table->foreignId('purchase_delivery_line_id')->nullable()->unique('stock_purchase_delivery_unique')
                ->constrained('procurement_delivery_lines', indexName: 'stock_purchase_delivery_foreign')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_stock_movements', function (Blueprint $table): void {
            $table->dropForeign('stock_purchase_delivery_foreign');
            $table->dropUnique('stock_purchase_delivery_unique');
            $table->dropColumn('purchase_delivery_line_id');
        });

        Schema::dropIfExists('procurement_delivery_lines');
        Schema::dropIfExists('procurement_deliveries');
        Schema::dropIfExists('procurement_order_lines');
        Schema::dropIfExists('procurement_orders');
        Schema::dropIfExists('procurement_suppliers');
    }
};
