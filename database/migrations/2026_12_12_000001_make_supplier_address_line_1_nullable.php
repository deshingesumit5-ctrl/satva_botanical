<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_addresses') && Schema::hasColumn('supplier_addresses', 'address_line_1')) {
            Schema::table('supplier_addresses', function (Blueprint $table) {
                $table->text('address_line_1')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_addresses') && Schema::hasColumn('supplier_addresses', 'address_line_1')) {
            DB::table('supplier_addresses')->whereNull('address_line_1')->update(['address_line_1' => '']);
            Schema::table('supplier_addresses', function (Blueprint $table) {
                $table->text('address_line_1')->nullable(false)->change();
            });
        }
    }
};
