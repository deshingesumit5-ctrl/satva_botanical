<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('material_categories')) {
            Schema::create('material_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('code', 30);
                $table->foreignId('parent_id')->nullable()->constrained('material_categories')->nullOnDelete();
                $table->text('description')->nullable();
                $table->foreignId('default_uom_id')->nullable()->constrained('uoms')->nullOnDelete();
                $table->boolean('purchase_applicable')->default(false);
                $table->boolean('production_consumption_applicable')->default(false);
                $table->boolean('production_output_applicable')->default(false);
                $table->boolean('inventory_applicable')->default(true);
                $table->boolean('sales_applicable')->default(false);
                $table->boolean('qc_applicable')->default(false);
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['status']);
                $table->index(['parent_id']);
            });
        }

        if (!Schema::hasColumn('materials', 'category_id')) {
            Schema::table('materials', function (Blueprint $table) {
                $table->foreignId('category_id')->nullable()->after('material_category')
                    ->constrained('material_categories')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Additive migration rule: do not drop existing columns or data on rollback.
    }
};
