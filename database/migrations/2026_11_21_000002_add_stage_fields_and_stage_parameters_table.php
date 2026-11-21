<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stages')) {
            Schema::table('stages', function (Blueprint $table) {
                if (!Schema::hasColumn('stages', 'allow_multiple_entry')) {
                    $table->boolean('allow_multiple_entry')->default(true)->after('qc_available');
                }
                if (!Schema::hasColumn('stages', 'equipment_mandatory')) {
                    $table->boolean('equipment_mandatory')->default(true)->after('allow_multiple_entry');
                }
                if (!Schema::hasColumn('stages', 'input_type')) {
                    $table->string('input_type', 100)->nullable()->after('equipment_mandatory');
                }
                if (!Schema::hasColumn('stages', 'output_type')) {
                    $table->string('output_type', 100)->nullable()->after('input_type');
                }
            });
        }

        if (!Schema::hasTable('stage_parameters')) {
            Schema::create('stage_parameters', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stage_id')->constrained('stages')->cascadeOnDelete();
                $table->foreignId('parameter_id')->constrained('parameters')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(1);
                $table->timestamps();

                $table->unique(['stage_id', 'parameter_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_parameters');

        if (Schema::hasTable('stages')) {
            Schema::table('stages', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['allow_multiple_entry', 'equipment_mandatory', 'input_type', 'output_type'],
                    fn ($col) => Schema::hasColumn('stages', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
