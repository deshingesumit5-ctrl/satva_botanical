<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('inventory_transactions')) {
            Schema::create('inventory_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_number', 50)->unique();
                $table->string('transaction_source_type', 40);
                $table->string('source_document_type', 80)->nullable();
                $table->unsignedBigInteger('source_document_id')->nullable();
                $table->string('source_document_no', 80)->nullable();
                $table->dateTime('transaction_date');
                $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
                $table->enum('status', ['Draft', 'Posted', 'Reversed'])->default('Posted');
                $table->unsignedBigInteger('reversed_transaction_id')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->index(['transaction_source_type', 'transaction_date'], 'inv_tx_src_date_idx');
                $table->index(['warehouse_id', 'status'], 'inv_tx_wh_status_idx');
            });
        }

        if (!Schema::hasTable('inventory_transaction_details')) {
            Schema::create('inventory_transaction_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inventory_transaction_id')->constrained('inventory_transactions')->cascadeOnDelete();
                $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('stock_lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->nullOnDelete();
                $table->string('transaction_type', 40);
                $table->decimal('inward_quantity', 14, 4)->default(0);
                $table->decimal('outward_quantity', 14, 4)->default(0);
                $table->unsignedBigInteger('uom_id')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->index(['material_id', 'warehouse_id'], 'inv_txd_mat_wh_idx');
                $table->index(['stock_lot_id', 'storage_location_id'], 'inv_txd_lot_loc_idx');
            });
        }

        if (!Schema::hasTable('inventory_location_balances')) {
            Schema::create('inventory_location_balances', function (Blueprint $table) {
                $table->id();
                $table->string('item_key', 40);
                $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('stock_lot_id')->constrained('stock_lots')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->nullOnDelete();
                $table->unsignedBigInteger('location_key')->default(0);
                $table->decimal('physical_quantity', 14, 4)->default(0);
                $table->decimal('reserved_quantity', 14, 4)->default(0);
                $table->decimal('available_quantity', 14, 4)->default(0);
                $table->string('qc_status', 30)->default('QC Approved');
                $table->unsignedBigInteger('last_transaction_id')->nullable();
                $table->timestamps();

                $table->unique(['item_key', 'stock_lot_id', 'warehouse_id', 'location_key'], 'inv_loc_bal_unique');
                $table->index(['warehouse_id', 'storage_location_id'], 'inv_loc_bal_wh_loc_idx');
                $table->index(['material_id', 'qc_status'], 'inv_loc_bal_mat_qc_idx');
            });
        }

        if (!Schema::hasTable('inventory_reservations')) {
            Schema::create('inventory_reservations', function (Blueprint $table) {
                $table->id();
                $table->string('reservation_code', 40)->unique();
                $table->string('source_type', 40);
                $table->unsignedBigInteger('source_document_id')->nullable();
                $table->string('source_document_no', 80)->nullable();
                $table->foreignId('material_id')->nullable()->constrained('materials')->nullOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('stock_lot_id')->constrained('stock_lots')->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->nullOnDelete();
                $table->decimal('reserved_quantity', 14, 4);
                $table->decimal('consumed_quantity', 14, 4)->default(0);
                $table->decimal('released_quantity', 14, 4)->default(0);
                $table->enum('status', ['Active', 'Partially Consumed', 'Consumed', 'Released', 'Cancelled'])->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['source_type', 'source_document_id'], 'inv_res_src_idx');
                $table->index(['stock_lot_id', 'status'], 'inv_res_lot_status_idx');
            });
        }

        if (!Schema::hasTable('inventory_audit_logs')) {
            Schema::create('inventory_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('inventory_transaction_id')->nullable();
                $table->string('action_type', 40);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->text('reason')->nullable();
                $table->unsignedBigInteger('performed_by')->nullable();
                $table->timestamp('performed_at')->useCurrent();

                $table->index(['inventory_transaction_id', 'performed_at'], 'inv_audit_tx_time_idx');
            });
        }

        Schema::table('stock_transfers', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_transfers', 'from_storage_location_id')) {
                $table->foreignId('from_storage_location_id')->nullable()->after('from_warehouse_id')->constrained('storage_locations')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_transfers', 'to_storage_location_id')) {
                $table->foreignId('to_storage_location_id')->nullable()->after('to_warehouse_id')->constrained('storage_locations')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_transfers', 'status')) {
                $table->string('status', 30)->default('Posted')->after('reason');
            }
        });

        Schema::table('stock_adjustments', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_adjustments', 'storage_location_id')) {
                $table->foreignId('storage_location_id')->nullable()->after('warehouse_id')->constrained('storage_locations')->nullOnDelete();
            }
        });

        // Backfill inventory_location_balances from existing active/exhausted posted stock_lots
        $now = now();
        $lots = DB::table('stock_lots')
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->select('stock_lots.*')
            ->get();

        foreach ($lots as $lot) {
            $itemKey = $lot->material_id ? ('M-' . $lot->material_id) : ('P-' . ($lot->product_id ?? 0));
            $locKey = (int) ($lot->storage_location_id ?? 0);
            $avail = (float) $lot->available_qty;
            $resv = (float) $lot->reserved_qty;
            $phys = round($avail + $resv, 4);

            DB::table('inventory_location_balances')->updateOrInsert(
                [
                    'item_key'     => $itemKey,
                    'stock_lot_id' => $lot->id,
                    'warehouse_id' => $lot->warehouse_id,
                    'location_key' => $locKey,
                ],
                [
                    'material_id'         => $lot->material_id,
                    'product_id'          => $lot->product_id,
                    'storage_location_id' => $lot->storage_location_id,
                    'physical_quantity'   => $phys,
                    'reserved_quantity'   => $resv,
                    'available_quantity'  => $avail,
                    'qc_status'           => $lot->qc_status ?? 'QC Approved',
                    'created_at'          => $lot->created_at ?? $now,
                    'updated_at'          => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_audit_logs');
        Schema::dropIfExists('inventory_reservations');
        Schema::dropIfExists('inventory_location_balances');
        Schema::dropIfExists('inventory_transaction_details');
        Schema::dropIfExists('inventory_transactions');
    }
};
