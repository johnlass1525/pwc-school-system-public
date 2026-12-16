<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_requests', function (Blueprint $table): void {
            $table->string('purchase_approval_stage', 20)->nullable()->index('warehouse_purchase_approval_stage');
        });

        Schema::table('warehouse_request_lines', function (Blueprint $table): void {
            $table->foreignId('inventory_item_id')->nullable()->change();
            $table->string('requested_item_name', 150)->nullable();
            $table->text('specifications')->nullable();
        });

        Schema::table('procurement_quotation_lines', function (Blueprint $table): void {
            $table->text('offer_details')->nullable();
        });

        Schema::create('purchase_approval_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained('procurement_quotations')->restrictOnDelete();
            $table->string('stage', 20);
            $table->string('decision', 24);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('warehouse_request_lines')->whereNull('inventory_item_id')->exists()
            || DB::table('purchase_approval_events')->exists()
            || DB::table('procurement_quotation_lines')->whereNotNull('offer_details')->exists()
            || DB::table('warehouse_requests')->whereNotNull('purchase_approval_stage')->exists()) {
            throw new RuntimeException('Keep the non-catalog requests and their purchase approval history before rolling back.');
        }

        Schema::dropIfExists('purchase_approval_events');
        Schema::table('procurement_quotation_lines', function (Blueprint $table): void {
            $table->dropColumn('offer_details');
        });
        Schema::table('warehouse_request_lines', function (Blueprint $table): void {
            $table->foreignId('inventory_item_id')->nullable(false)->change();
            $table->dropColumn(['requested_item_name', 'specifications']);
        });
        Schema::table('warehouse_requests', function (Blueprint $table): void {
            $table->dropIndex('warehouse_purchase_approval_stage');
            $table->dropColumn('purchase_approval_stage');
        });
    }
};
