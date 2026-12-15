<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('warehouse_request_lines', 'reserved_quantity')) {
            Schema::table('warehouse_request_lines', function (Blueprint $table): void {
                $table->unsignedInteger('reserved_quantity')->default(0);
            });
        }

        DB::table('warehouse_request_lines')->whereIn('warehouse_request_id', DB::table('warehouse_requests')
            ->select('id')->where('type', 'department')->where('status', 'approved'))
            ->update(['reserved_quantity' => DB::raw('quantity')]);
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $pending = DB::table('warehouse_request_lines')->whereIn('warehouse_request_id', DB::table('warehouse_requests')
                ->select('id')->where('type', 'department')->where('status', 'pending'))->where('reserved_quantity', '>', 0);
            (clone $pending)->selectRaw('inventory_item_id, SUM(reserved_quantity) AS held')
                ->groupBy('inventory_item_id')->orderBy('inventory_item_id')
                ->each(fn (object $line): int => DB::table('payroll_inventory_items')->where('id', $line->inventory_item_id)
                    ->decrement('reserved', (int) $line->held));
            $pending->update(['reserved_quantity' => 0]);
        });

        Schema::table('warehouse_request_lines', function (Blueprint $table): void {
            $table->dropColumn('reserved_quantity');
        });
    }
};
