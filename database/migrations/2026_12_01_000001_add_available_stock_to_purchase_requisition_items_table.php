<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_requisition_items') && !Schema::hasColumn('purchase_requisition_items', 'available_stock')) {
            Schema::table('purchase_requisition_items', function (Blueprint $table) {
                $table->decimal('available_stock', 12, 4)->nullable()->after('material_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_requisition_items') && Schema::hasColumn('purchase_requisition_items', 'available_stock')) {
            Schema::table('purchase_requisition_items', function (Blueprint $table) {
                $table->dropColumn('available_stock');
            });
        }
    }
};
