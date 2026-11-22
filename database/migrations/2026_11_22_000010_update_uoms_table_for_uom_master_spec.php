<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uoms', function (Blueprint $table) {
            if (!Schema::hasColumn('uoms', 'uom_type')) {
                $table->string('uom_type', 50)->nullable()->after('category');
            }
            if (!Schema::hasColumn('uoms', 'description')) {
                $table->text('description')->nullable()->after('decimal_precision');
            }
        });

        // Migrate legacy category enum values to uom_type, preserving existing rows and stock/process eligibility.
        $rows = DB::table('uoms')->get(['id', 'uom_code', 'category', 'uom_type']);
        foreach ($rows as $row) {
            if (!empty($row->uom_type)) {
                continue;
            }

            $oldCat = trim((string) ($row->category ?? ''));
            $mapped = match ($oldCat) {
                'Weight' => 'Weight',
                'Volume' => 'Volume',
                'Count' => 'Quantity / Count',
                'Time' => 'Time',
                'Temperature' => 'Temperature',
                'Pressure' => 'Pressure',
                'Length' => 'Length',
                'Area' => 'Area',
                'Measurement', 'Other', '' => 'Other',
                default => 'Other',
            };

            DB::table('uoms')->where('id', $row->id)->update(['uom_type' => $mapped]);
        }
    }

    public function down(): void
    {
        // Additive migration rule: do not drop existing columns or data on rollback.
    }
};
