<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customers') && !Schema::hasColumn('customers', 'payment_terms_days')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->unsignedInteger('payment_terms_days')->nullable();
            });
        }

        if (Schema::hasTable('parameters')) {
            Schema::table('parameters', function (Blueprint $table) {
                if (!Schema::hasColumn('parameters', 'min_value')) {
                    $table->decimal('min_value', 14, 4)->nullable();
                }
                if (!Schema::hasColumn('parameters', 'max_value')) {
                    $table->decimal('max_value', 14, 4)->nullable();
                }
                if (!Schema::hasColumn('parameters', 'target_value')) {
                    $table->string('target_value', 100)->nullable();
                }
                if (!Schema::hasColumn('parameters', 'is_mandatory')) {
                    $table->boolean('is_mandatory')->default(false);
                }
            });
        }

        if (Schema::hasTable('equipments') && !Schema::hasColumn('equipments', 'capacity_uom')) {
            Schema::table('equipments', function (Blueprint $table) {
                $table->string('capacity_uom', 50)->nullable();
            });
        }

        if (Schema::hasTable('qc_tests')) {
            Schema::table('qc_tests', function (Blueprint $table) {
                if (!Schema::hasColumn('qc_tests', 'standard_min')) {
                    $table->decimal('standard_min', 14, 3)->nullable();
                }
                if (!Schema::hasColumn('qc_tests', 'standard_max')) {
                    $table->decimal('standard_max', 14, 3)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'payment_terms_days')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('payment_terms_days');
            });
        }

        if (Schema::hasTable('parameters')) {
            $drop = array_values(array_filter(
                ['min_value', 'max_value', 'target_value', 'is_mandatory'],
                fn ($col) => Schema::hasColumn('parameters', $col)
            ));
            if ($drop !== []) {
                Schema::table('parameters', function (Blueprint $table) use ($drop) {
                    $table->dropColumn($drop);
                });
            }
        }

        if (Schema::hasTable('equipments') && Schema::hasColumn('equipments', 'capacity_uom')) {
            Schema::table('equipments', function (Blueprint $table) {
                $table->dropColumn('capacity_uom');
            });
        }

        if (Schema::hasTable('qc_tests')) {
            $drop = array_values(array_filter(
                ['standard_min', 'standard_max'],
                fn ($col) => Schema::hasColumn('qc_tests', $col)
            ));
            if ($drop !== []) {
                Schema::table('qc_tests', function (Blueprint $table) use ($drop) {
                    $table->dropColumn($drop);
                });
            }
        }
    }
};
