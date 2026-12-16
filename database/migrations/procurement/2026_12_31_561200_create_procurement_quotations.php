<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_quotations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('procurement_suppliers')->restrictOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference', 100);
            $table->date('quoted_on');
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('delivery_days')->nullable();
            $table->text('terms')->nullable();
            $table->decimal('total', 12, 2);
            $table->timestamps();
            $table->unique(['warehouse_request_id', 'supplier_id'], 'proc_quote_request_supplier_unique');
        });

        Schema::create('procurement_quotation_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('procurement_quotation_id')->constrained('procurement_quotations', indexName: 'proc_quote_line_quote_fk')->restrictOnDelete();
            $table->foreignId('warehouse_request_line_id')->constrained('warehouse_request_lines', indexName: 'proc_quote_line_request_fk')->restrictOnDelete();
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('total', 12, 2);
            $table->timestamps();
            $table->unique(['procurement_quotation_id', 'warehouse_request_line_id'], 'proc_quote_line_request_unique');
        });

        Schema::table('warehouse_requests', function (Blueprint $table): void {
            $table->foreignId('selected_quotation_id')->nullable()->constrained('procurement_quotations')->restrictOnDelete();
            $table->foreignId('quotation_selected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('quotation_selected_at')->nullable();
        });

        Schema::table('procurement_orders', function (Blueprint $table): void {
            $table->foreignId('procurement_quotation_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('procurement_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('procurement_quotation_id');
        });

        Schema::table('warehouse_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('selected_quotation_id');
            $table->dropConstrainedForeignId('quotation_selected_by');
            $table->dropColumn('quotation_selected_at');
        });

        Schema::dropIfExists('procurement_quotation_lines');
        Schema::dropIfExists('procurement_quotations');
    }
};
