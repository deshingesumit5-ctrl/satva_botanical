<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('location_generation_logs')) {
            Schema::create('location_generation_logs', function (Blueprint $table) {
                $table->id();
                $table->string('generation_code', 40)->unique();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->foreignId('structure_id')->constrained('warehouse_location_structures')->cascadeOnDelete();
                $table->unsignedInteger('configuration_version')->default(1);
                $table->enum('generation_type', ['Initial', 'Incremental', 'Retry'])->default('Initial');
                $table->enum('generation_scope', ['Full Configuration', 'Selected Parent'])->default('Full Configuration');
                $table->unsignedBigInteger('target_parent_location_id')->nullable();
                $table->unsignedBigInteger('target_location_type_id')->nullable();
                $table->unsignedInteger('additional_count')->nullable();
                $table->unsignedBigInteger('expected_count')->default(0);
                $table->unsignedBigInteger('generated_count')->default(0);
                $table->unsignedBigInteger('failed_count')->default(0);
                $table->string('current_location_type', 100)->nullable();
                $table->json('level_progress_json')->nullable();
                $table->enum('status', ['Draft', 'Preview', 'Queued', 'Processing', 'Completed', 'Partially Failed', 'Failed', 'Cancelled'])->default('Preview');
                $table->string('idempotency_key', 100)->nullable()->unique();
                $table->text('remarks')->nullable();
                $table->text('error_summary')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedBigInteger('generated_by')->nullable();
                $table->timestamps();

                $table->index(['warehouse_id', 'status']);
                $table->index(['structure_id', 'generation_type']);
            });
        }

        if (!Schema::hasTable('location_generation_errors')) {
            Schema::create('location_generation_errors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('generation_id')->constrained('location_generation_logs')->cascadeOnDelete();
                $table->unsignedBigInteger('location_type_id')->nullable();
                $table->unsignedBigInteger('parent_location_id')->nullable();
                $table->string('expected_location_code', 150)->nullable();
                $table->string('location_name', 150)->nullable();
                $table->string('hierarchy_path', 500)->nullable();
                $table->boolean('is_inventory_storage')->default(false);
                $table->text('error_message');
                $table->boolean('resolved')->default(false);
                $table->timestamp('failed_at')->useCurrent();
                $table->timestamps();

                $table->index(['generation_id', 'resolved']);
            });
        }

        // Drop legacy global unique index on location_code and widen column
        $driver = DB::getDriverName();
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $indexes = collect(DB::select('SHOW INDEX FROM storage_locations'))->pluck('Key_name')->unique()->all();
            if (in_array('storage_locations_location_code_unique', $indexes, true)) {
                DB::statement('ALTER TABLE storage_locations DROP INDEX storage_locations_location_code_unique');
            }
            DB::statement('ALTER TABLE storage_locations MODIFY COLUMN location_code VARCHAR(150) NOT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE storage_locations DROP CONSTRAINT IF EXISTS storage_locations_location_code_unique');
            DB::statement('DROP INDEX IF EXISTS storage_locations_location_code_unique');
            DB::statement('ALTER TABLE storage_locations ALTER COLUMN location_code TYPE VARCHAR(150)');
        }

        Schema::table('storage_locations', function (Blueprint $table) {
            if (!Schema::hasColumn('storage_locations', 'location_type_id')) {
                $table->foreignId('location_type_id')->nullable()->after('warehouse_id')->constrained('location_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('storage_locations', 'parent_location_id')) {
                $table->unsignedBigInteger('parent_location_id')->nullable()->after('location_type_id');
            }
            if (!Schema::hasColumn('storage_locations', 'structure_id')) {
                $table->foreignId('structure_id')->nullable()->after('parent_location_id')->constrained('warehouse_location_structures')->nullOnDelete();
            }
            if (!Schema::hasColumn('storage_locations', 'configuration_version')) {
                $table->unsignedInteger('configuration_version')->nullable()->after('structure_id');
            }
            if (!Schema::hasColumn('storage_locations', 'generation_id')) {
                $table->foreignId('generation_id')->nullable()->after('configuration_version')->constrained('location_generation_logs')->nullOnDelete();
            }
            if (!Schema::hasColumn('storage_locations', 'creation_type')) {
                $table->string('creation_type', 20)->default('Manual')->after('generation_id');
            }
            if (!Schema::hasColumn('storage_locations', 'hierarchy_path')) {
                $table->string('hierarchy_path', 500)->nullable()->after('name');
            }
            if (!Schema::hasColumn('storage_locations', 'is_inventory_storage')) {
                $table->boolean('is_inventory_storage')->default(true)->after('hierarchy_path');
            }
            if (!Schema::hasColumn('storage_locations', 'capacity')) {
                $table->decimal('capacity', 14, 4)->nullable()->after('is_inventory_storage');
            }
            if (!Schema::hasColumn('storage_locations', 'capacity_uom_id')) {
                $table->foreignId('capacity_uom_id')->nullable()->after('capacity')->constrained('uoms')->nullOnDelete();
            }
            if (!Schema::hasColumn('storage_locations', 'remarks')) {
                $table->text('remarks')->nullable()->after('description');
            }
            if (!Schema::hasColumn('storage_locations', 'deactivation_reason')) {
                $table->text('deactivation_reason')->nullable()->after('status');
            }
            if (!Schema::hasColumn('storage_locations', 'deactivated_by')) {
                $table->unsignedBigInteger('deactivated_by')->nullable()->after('deactivation_reason');
            }
            if (!Schema::hasColumn('storage_locations', 'deactivated_at')) {
                $table->timestamp('deactivated_at')->nullable()->after('deactivated_by');
            }
            if (!Schema::hasColumn('storage_locations', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('deactivated_at');
            }
            if (!Schema::hasColumn('storage_locations', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
        });

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $updatedIndexes = collect(DB::select('SHOW INDEX FROM storage_locations'))->pluck('Key_name')->unique()->all();
        } elseif ($driver === 'pgsql') {
            $updatedIndexes = collect(DB::select("SELECT indexname FROM pg_indexes WHERE tablename = 'storage_locations'"))->pluck('indexname')->unique()->all();
        } else {
            $updatedIndexes = [];
        }
        Schema::table('storage_locations', function (Blueprint $table) use ($updatedIndexes) {
            if (!in_array('storage_loc_wh_code_unique', $updatedIndexes, true)) {
                $table->unique(['warehouse_id', 'location_code'], 'storage_loc_wh_code_unique');
            }
            if (!in_array('storage_loc_wh_parent_idx', $updatedIndexes, true)) {
                $table->index(['warehouse_id', 'parent_location_id'], 'storage_loc_wh_parent_idx');
            }
            if (!in_array('storage_loc_wh_type_idx', $updatedIndexes, true)) {
                $table->index(['warehouse_id', 'location_type_id'], 'storage_loc_wh_type_idx');
            }
            if (!in_array('storage_loc_wh_status_inv_idx', $updatedIndexes, true)) {
                $table->index(['warehouse_id', 'status', 'is_inventory_storage'], 'storage_loc_wh_status_inv_idx');
            }
        });

        // Self-FK for parent_location_id
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $fks = collect(DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'storage_locations' AND COLUMN_NAME = 'parent_location_id' AND REFERENCED_TABLE_NAME IS NOT NULL"))->pluck('CONSTRAINT_NAME')->all();
        } elseif ($driver === 'pgsql') {
            $fks = collect(DB::select("SELECT constraint_name FROM information_schema.table_constraints WHERE table_name = 'storage_locations' AND constraint_type = 'FOREIGN KEY' AND constraint_name = 'storage_loc_parent_fk'"))->pluck('constraint_name')->all();
        } else {
            $fks = [];
        }
        if (empty($fks)) {
            Schema::table('storage_locations', function (Blueprint $table) {
                $table->foreign('parent_location_id', 'storage_loc_parent_fk')
                    ->references('id')
                    ->on('storage_locations')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('location_generation_errors');
        Schema::dropIfExists('location_generation_logs');
    }
};
