<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('warehouse_location_structures')) {
            Schema::create('warehouse_location_structures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->string('configuration_code', 50)->unique();
                $table->string('configuration_name', 150);
                $table->unsignedInteger('version_number')->default(1);
                $table->date('effective_from')->nullable();
                $table->enum('status', ['Draft', 'Confirmed', 'Active', 'Inactive'])->default('Draft');
                $table->unsignedInteger('total_levels')->default(0);
                $table->unsignedBigInteger('expected_location_count')->default(0);
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->unsignedBigInteger('activated_by')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['warehouse_id', 'status']);
                $table->unique(['warehouse_id', 'version_number'], 'wh_loc_struct_wh_ver_unique');
            });
        }

        if (!Schema::hasTable('warehouse_location_structure_details')) {
            Schema::create('warehouse_location_structure_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('structure_id')->constrained('warehouse_location_structures')->cascadeOnDelete();
                $table->foreignId('location_type_id')->constrained('location_types')->restrictOnDelete();
                $table->unsignedBigInteger('parent_location_type_id')->nullable();
                $table->unsignedInteger('hierarchy_sequence')->default(1);
                $table->unsignedInteger('number_of_children')->default(1);
                $table->string('location_code_prefix', 20);
                $table->string('numbering_format', 30)->default('NUMERIC_PADDED');
                $table->unsignedInteger('starting_number')->default(1);
                $table->unsignedTinyInteger('number_of_digits')->default(2);
                $table->string('separator', 5)->default('-');
                $table->boolean('allow_inventory_storage')->default(false);
                $table->unsignedBigInteger('expected_count')->default(0);
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->timestamps();

                $table->foreign('parent_location_type_id', 'wh_lsd_parent_type_fk')
                    ->references('id')
                    ->on('location_types')
                    ->nullOnDelete();
                $table->index(['structure_id', 'hierarchy_sequence'], 'wh_lsd_struct_seq_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_location_structure_details');
        Schema::dropIfExists('warehouse_location_structures');
    }
};
