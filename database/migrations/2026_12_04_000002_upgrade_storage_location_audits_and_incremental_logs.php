<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('storage_location_audits')) {
            Schema::table('storage_location_audits', function (Blueprint $table) {
                if (!Schema::hasColumn('storage_location_audits', 'field_name')) {
                    $table->string('field_name', 100)->nullable()->after('action_type');
                }
                if (!Schema::hasColumn('storage_location_audits', 'reference_id')) {
                    $table->string('reference_id', 100)->nullable()->after('reason');
                }
            });
        }

        if (Schema::hasTable('location_generation_logs')) {
            Schema::table('location_generation_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('location_generation_logs', 'generate_descendants')) {
                    $table->boolean('generate_descendants')->default(true)->after('additional_count');
                }
                if (!Schema::hasColumn('location_generation_logs', 'starting_number')) {
                    $table->unsignedInteger('starting_number')->nullable()->after('generate_descendants');
                }
            });

            // Make structure_id nullable so Incremental Addition without descendants can run without a structure
            $fks = Schema::getForeignKeys('location_generation_logs');
            foreach ($fks as $fk) {
                if (in_array('structure_id', $fk['columns'] ?? [], true) && !empty($fk['name'])) {
                    Schema::table('location_generation_logs', function (Blueprint $table) use ($fk) {
                        $table->dropForeign($fk['name']);
                    });
                }
            }

            Schema::table('location_generation_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('structure_id')->nullable()->change();
                $table->foreign('structure_id', 'loc_gen_logs_structure_fk')
                    ->references('id')
                    ->on('warehouse_location_structures')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('location_generation_logs')) {
            Schema::table('location_generation_logs', function (Blueprint $table) {
                if (Schema::hasColumn('location_generation_logs', 'starting_number')) {
                    $table->dropColumn('starting_number');
                }
                if (Schema::hasColumn('location_generation_logs', 'generate_descendants')) {
                    $table->dropColumn('generate_descendants');
                }
            });
        }

        if (Schema::hasTable('storage_location_audits')) {
            Schema::table('storage_location_audits', function (Blueprint $table) {
                if (Schema::hasColumn('storage_location_audits', 'reference_id')) {
                    $table->dropColumn('reference_id');
                }
                if (Schema::hasColumn('storage_location_audits', 'field_name')) {
                    $table->dropColumn('field_name');
                }
            });
        }
    }
};
