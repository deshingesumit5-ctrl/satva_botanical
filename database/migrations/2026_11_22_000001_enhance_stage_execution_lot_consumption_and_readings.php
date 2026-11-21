<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('batch_material_consumptions')) {
            Schema::table('batch_material_consumptions', function (Blueprint $table) {
                if (!Schema::hasColumn('batch_material_consumptions', 'batch_stage_execution_id')) {
                    $table->foreignId('batch_stage_execution_id')
                        ->nullable()
                        ->after('recipe_stage_id')
                        ->constrained('batch_stage_executions')
                        ->nullOnDelete();
                }
                if (!Schema::hasColumn('batch_material_consumptions', 'status')) {
                    $table->string('status', 30)->default('Draft')->after('net_consumed_qty');
                }
                if (!Schema::hasColumn('batch_material_consumptions', 'consumed_at')) {
                    $table->dateTime('consumed_at')->nullable()->after('status');
                }
                if (!Schema::hasColumn('batch_material_consumptions', 'stock_ledger_id')) {
                    $table->unsignedBigInteger('stock_ledger_id')->nullable()->after('consumed_at');
                }
            });

            // Make stock_lot_id nullable so draft rows can exist before a lot is selected
            Schema::table('batch_material_consumptions', function (Blueprint $table) {
                $table->unsignedBigInteger('stock_lot_id')->nullable()->change();
            });
        }

        if (Schema::hasTable('batch_stage_executions')) {
            Schema::table('batch_stage_executions', function (Blueprint $table) {
                if (!Schema::hasColumn('batch_stage_executions', 'inventory_deducted_at')) {
                    $table->dateTime('inventory_deducted_at')->nullable()->after('completed_at');
                }
            });
        }

        if (Schema::hasTable('batch_parameter_readings')) {
            Schema::table('batch_parameter_readings', function (Blueprint $table) {
                if (!Schema::hasColumn('batch_parameter_readings', 'reading_history')) {
                    $table->json('reading_history')->nullable()->after('remarks');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('batch_parameter_readings') && Schema::hasColumn('batch_parameter_readings', 'reading_history')) {
            Schema::table('batch_parameter_readings', function (Blueprint $table) {
                $table->dropColumn('reading_history');
            });
        }

        if (Schema::hasTable('batch_stage_executions') && Schema::hasColumn('batch_stage_executions', 'inventory_deducted_at')) {
            Schema::table('batch_stage_executions', function (Blueprint $table) {
                $table->dropColumn('inventory_deducted_at');
            });
        }

        if (Schema::hasTable('batch_material_consumptions')) {
            Schema::table('batch_material_consumptions', function (Blueprint $table) {
                if (Schema::hasColumn('batch_material_consumptions', 'batch_stage_execution_id')) {
                    $table->dropForeign(['batch_stage_execution_id']);
                    $table->dropColumn('batch_stage_execution_id');
                }
                $cols = array_values(array_filter(
                    ['status', 'consumed_at', 'stock_ledger_id'],
                    fn ($col) => Schema::hasColumn('batch_material_consumptions', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
