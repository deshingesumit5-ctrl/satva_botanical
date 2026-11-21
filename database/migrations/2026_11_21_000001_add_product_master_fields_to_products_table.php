<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (!Schema::hasColumn('products', 'purchase_price')) {
                    $table->decimal('purchase_price', 12, 2)->default(0)->after('base_uom_id');
                }
                if (!Schema::hasColumn('products', 'selling_price')) {
                    $table->decimal('selling_price', 12, 2)->default(0)->after('purchase_price');
                }
                if (!Schema::hasColumn('products', 'gst_rate')) {
                    $table->decimal('gst_rate', 5, 2)->default(0)->after('selling_price');
                }
                if (!Schema::hasColumn('products', 'part_number')) {
                    $table->string('part_number', 60)->nullable()->default('0')->after('gst_rate');
                }
                if (!Schema::hasColumn('products', 'rack_number')) {
                    $table->string('rack_number', 60)->nullable()->default('0')->after('part_number');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['purchase_price', 'selling_price', 'gst_rate', 'part_number', 'rack_number'],
                    fn ($col) => Schema::hasColumn('products', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
