<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'moq')) {
                $table->decimal('moq', 12, 4)->nullable()->default(0)->after('min_stock');
            }
            if (!Schema::hasColumn('products', 'gst_applicable')) {
                $table->boolean('gst_applicable')->default(true)->after('selling_price');
            }
            if (!Schema::hasColumn('products', 'cess_applicable')) {
                $table->boolean('cess_applicable')->default(false)->after('gst_rate');
            }
            if (!Schema::hasColumn('products', 'cess_rate')) {
                $table->decimal('cess_rate', 5, 2)->nullable()->after('cess_applicable');
            }
            if (!Schema::hasColumn('products', 'default_warehouse_id')) {
                $table->foreignId('default_warehouse_id')
                    ->nullable()
                    ->after('rack_number')
                    ->constrained('warehouses')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'default_storage_location_id')) {
                $table->foreignId('default_storage_location_id')
                    ->nullable()
                    ->after('default_warehouse_id')
                    ->constrained('storage_locations')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'shelf_life_applicable')) {
                $table->boolean('shelf_life_applicable')->default(false)->after('batch_tracking');
            }
            if (!Schema::hasColumn('products', 'shelf_life_unit')) {
                $table->string('shelf_life_unit', 20)->default('Months')->after('shelf_life');
            }
            if (!Schema::hasColumn('products', 'remarks')) {
                $table->text('remarks')->nullable()->after('storage_instructions');
            }
        });

        // Safely backfill existing product records
        DB::table('products')->where(function ($q) {
            $q->where('gst_rate', '>', 0)->orWhereNull('gst_applicable');
        })->update(['gst_applicable' => true]);

        DB::table('products')
            ->whereNotNull('shelf_life')
            ->where('shelf_life', '>', 0)
            ->update(['shelf_life_applicable' => true]);

        DB::table('products')
            ->where(function ($q) {
                $q->whereNull('shelf_life_unit')->orWhere('shelf_life_unit', '');
            })
            ->update(['shelf_life_unit' => 'Months']);
    }

    public function down(): void
    {
        if (!Schema::hasTable('products')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'default_storage_location_id')) {
                $table->dropConstrainedForeignId('default_storage_location_id');
            }
            if (Schema::hasColumn('products', 'default_warehouse_id')) {
                $table->dropConstrainedForeignId('default_warehouse_id');
            }

            $dropCols = array_values(array_filter([
                'moq',
                'gst_applicable',
                'cess_applicable',
                'cess_rate',
                'shelf_life_applicable',
                'shelf_life_unit',
                'remarks',
            ], fn ($col) => Schema::hasColumn('products', $col)));

            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
