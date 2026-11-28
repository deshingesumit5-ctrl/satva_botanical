<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materials', function (Blueprint $table) {
            if (!Schema::hasColumn('materials', 'description')) {
                $table->text('description')->nullable()->after('category_id');
            }
            if (!Schema::hasColumn('materials', 'specification')) {
                $table->text('specification')->nullable()->after('description');
            }
            if (!Schema::hasColumn('materials', 'purchase_applicable')) {
                $table->boolean('purchase_applicable')->default(true)->after('base_uom_id');
            }
            if (!Schema::hasColumn('materials', 'production_consumption_applicable')) {
                $table->boolean('production_consumption_applicable')->default(true)->after('purchase_applicable');
            }
            if (!Schema::hasColumn('materials', 'production_output_applicable')) {
                $table->boolean('production_output_applicable')->default(false)->after('production_consumption_applicable');
            }
            if (!Schema::hasColumn('materials', 'inventory_applicable')) {
                $table->boolean('inventory_applicable')->default(true)->after('production_output_applicable');
            }
            if (!Schema::hasColumn('materials', 'sales_applicable')) {
                $table->boolean('sales_applicable')->default(false)->after('inventory_applicable');
            }
            if (!Schema::hasColumn('materials', 'reusable_recoverable')) {
                $table->boolean('reusable_recoverable')->default(false)->after('sales_applicable');
            }
            if (!Schema::hasColumn('materials', 'shelf_life_applicable')) {
                $table->boolean('shelf_life_applicable')->default(false)->after('lot_tracking');
            }
            if (!Schema::hasColumn('materials', 'shelf_life_days')) {
                $table->unsignedInteger('shelf_life_days')->nullable()->after('shelf_life');
            }
            if (!Schema::hasColumn('materials', 'reorder_level')) {
                $table->decimal('reorder_level', 12, 4)->default(0)->after('min_stock');
            }
            if (!Schema::hasColumn('materials', 'max_stock_level')) {
                $table->decimal('max_stock_level', 12, 4)->nullable()->after('reorder_level');
            }
            if (!Schema::hasColumn('materials', 'is_hazardous')) {
                $table->boolean('is_hazardous')->default(false)->after('qc_required');
            }
            if (!Schema::hasColumn('materials', 'remarks')) {
                $table->text('remarks')->nullable()->after('storage_condition');
            }
            if (!Schema::hasColumn('materials', 'gst_applicable')) {
                $table->boolean('gst_applicable')->default(false)->after('hsn_code');
            }
            if (!Schema::hasColumn('materials', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('gst_applicable');
            }
            if (!Schema::hasColumn('materials', 'cess_applicable')) {
                $table->boolean('cess_applicable')->default(false)->after('gst_rate');
            }
            if (!Schema::hasColumn('materials', 'cess_rate')) {
                $table->decimal('cess_rate', 5, 2)->nullable()->after('cess_applicable');
            }
            if (!Schema::hasColumn('materials', 'gst_effective_from')) {
                $table->date('gst_effective_from')->nullable()->after('cess_rate');
            }
            if (!Schema::hasColumn('materials', 'material_status')) {
                $table->string('material_status', 20)->default('Finalized')->after('status');
            }
            if (!Schema::hasColumn('materials', 'initial_stock_available')) {
                $table->boolean('initial_stock_available')->default(false)->after('material_status');
            }
            if (!Schema::hasColumn('materials', 'initial_stock_posted')) {
                $table->boolean('initial_stock_posted')->default(false)->after('initial_stock_available');
            }
            if (!Schema::hasColumn('materials', 'initial_stock_posted_at')) {
                $table->timestamp('initial_stock_posted_at')->nullable()->after('initial_stock_posted');
            }
            if (!Schema::hasColumn('materials', 'finalized_by')) {
                $table->unsignedBigInteger('finalized_by')->nullable()->after('initial_stock_posted_at');
            }
            if (!Schema::hasColumn('materials', 'finalized_at')) {
                $table->timestamp('finalized_at')->nullable()->after('finalized_by');
            }
            if (!Schema::hasColumn('materials', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('finalized_at');
            }
            if (!Schema::hasColumn('materials', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
        });

        // Backfill existing materials cleanly
        $categories = DB::table('material_categories')->get()->keyBy('id');
        foreach (DB::table('materials')->get() as $mat) {
            $cat = $mat->category_id ? ($categories[$mat->category_id] ?? null) : null;
            DB::table('materials')->where('id', $mat->id)->update([
                'material_status'                   => $mat->status === 'Active' ? 'Finalized' : 'Inactive',
                'shelf_life_applicable'             => $mat->shelf_life !== null,
                'shelf_life_days'                   => $mat->shelf_life,
                'purchase_applicable'               => $cat ? (bool) $cat->purchase_applicable : true,
                'production_consumption_applicable' => $cat ? (bool) $cat->production_consumption_applicable : true,
                'production_output_applicable'      => $cat ? (bool) $cat->production_output_applicable : false,
                'inventory_applicable'              => $cat ? (bool) $cat->inventory_applicable : true,
                'sales_applicable'                  => $cat ? (bool) $cat->sales_applicable : false,
                'finalized_at'                      => $mat->status === 'Active' ? ($mat->created_at ?? now()) : null,
            ]);
        }

        if (!Schema::hasTable('material_initial_stocks')) {
            Schema::create('material_initial_stocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
                $table->date('initial_stock_date')->nullable();
                $table->decimal('total_initial_quantity', 14, 4)->default(0);
                $table->foreignId('uom_id')->constrained('uoms');
                $table->string('posting_status', 20)->default('Not Posted'); // Not Posted, Posted, Failed
                $table->string('source_type', 30)->default('OPENING_STOCK');
                $table->string('inventory_transaction_reference', 100)->nullable()->unique();
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->timestamps();

                $table->unique('material_id');
            });
        }

        if (!Schema::hasTable('material_initial_stock_details')) {
            Schema::create('material_initial_stock_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('initial_stock_id')->constrained('material_initial_stocks')->cascadeOnDelete();
                $table->foreignId('lot_id')->nullable()->constrained('stock_lots')->nullOnDelete();
                $table->string('lot_number', 50)->nullable();
                $table->string('external_lot_number', 50)->nullable();
                $table->date('lot_creation_date')->nullable();
                $table->date('manufacturing_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->foreignId('warehouse_id')->constrained('warehouses');
                $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations')->nullOnDelete();
                $table->decimal('quantity', 14, 4);
                $table->foreignId('uom_id')->constrained('uoms');
                $table->string('qc_status', 30)->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->index(['initial_stock_id']);
                $table->index(['warehouse_id']);
                $table->index(['storage_location_id']);
            });
        }

        if (!Schema::hasTable('material_audit_logs')) {
            Schema::create('material_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('material_id')->constrained('materials')->cascadeOnDelete();
                $table->string('action_type', 30);
                $table->string('field_name', 100)->nullable();
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->unsignedBigInteger('performed_by')->nullable();
                $table->timestamp('performed_at')->useCurrent();

                $table->index(['material_id', 'performed_at']);
            });
        }

        // Extend stock_lots & stock_ledger to store OPENING_STOCK references and QC statuses cleanly
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE stock_lots MODIFY qc_status VARCHAR(30) NOT NULL DEFAULT 'QC Approved'");
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE stock_lots DROP CONSTRAINT IF EXISTS stock_lots_qc_status_check');
            DB::statement('ALTER TABLE stock_lots ALTER COLUMN qc_status TYPE VARCHAR(30)');
            DB::statement("ALTER TABLE stock_lots ALTER COLUMN qc_status SET DEFAULT 'QC Approved'");
        }

        Schema::table('stock_lots', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_lots', 'external_lot_number')) {
                $table->string('external_lot_number', 50)->nullable()->after('lot_number');
            }
            if (!Schema::hasColumn('stock_lots', 'source_type')) {
                $table->string('source_type', 40)->nullable()->after('grn_item_id')->index();
            }
            if (!Schema::hasColumn('stock_lots', 'source_reference_id')) {
                $table->unsignedBigInteger('source_reference_id')->nullable()->after('source_type');
            }
        });

        Schema::table('stock_ledger', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_ledger', 'storage_location_id')) {
                $table->foreignId('storage_location_id')->nullable()->after('warehouse_id')->constrained('storage_locations')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_ledger', 'source_type')) {
                $table->string('source_type', 40)->nullable()->after('transaction_type')->index();
            }
        });
    }

    public function down(): void
    {
        // Additive migration rule: preserve existing tables and data.
    }
};
