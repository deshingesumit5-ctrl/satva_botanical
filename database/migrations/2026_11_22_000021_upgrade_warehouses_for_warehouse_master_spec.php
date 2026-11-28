<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('warehouse_types')) {
            Schema::create('warehouse_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('name', 100)->unique();
                $table->text('description')->nullable();
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        $defaultTypes = [
            ['code' => 'WT-RM',  'name' => 'Raw Material',   'description' => 'Storage of raw materials'],
            ['code' => 'WT-CH',  'name' => 'Chemical',       'description' => 'Storage of chemicals'],
            ['code' => 'WT-SL',  'name' => 'Solvent',        'description' => 'Storage of solvents'],
            ['code' => 'WT-WIP', 'name' => 'WIP',            'description' => 'Storage of work-in-progress materials'],
            ['code' => 'WT-FG',  'name' => 'Finished Goods', 'description' => 'Storage of finished goods'],
            ['code' => 'WT-PKG', 'name' => 'Packaging',      'description' => 'Storage of packaging materials'],
            ['code' => 'WT-BYP', 'name' => 'By-product',     'description' => 'Storage of production by-products'],
            ['code' => 'WT-REC', 'name' => 'Recovery',       'description' => 'Storage of recovered materials'],
            ['code' => 'WT-WST', 'name' => 'Waste',          'description' => 'Storage of spent and waste materials'],
            ['code' => 'WT-REJ', 'name' => 'Rejected',       'description' => 'Storage of rejected and quarantine materials'],
            ['code' => 'WT-GEN', 'name' => 'General',        'description' => 'General warehouse storage'],
            ['code' => 'WT-OTH', 'name' => 'Other',          'description' => 'Other warehouse categories'],
        ];

        $now = now();
        foreach ($defaultTypes as $dt) {
            $exists = DB::table('warehouse_types')->where('name', $dt['name'])->orWhere('code', $dt['code'])->first();
            if (!$exists) {
                DB::table('warehouse_types')->insert(array_merge($dt, [
                    'status' => 'Active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // Replace hardcoded ENUM on warehouses.type with flexible VARCHAR(100)
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE warehouses MODIFY COLUMN type VARCHAR(100) NULL DEFAULT 'General'");
        } elseif (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE warehouses DROP CONSTRAINT IF EXISTS warehouses_type_check');
            DB::statement('ALTER TABLE warehouses ALTER COLUMN type TYPE VARCHAR(100)');
            DB::statement('ALTER TABLE warehouses ALTER COLUMN type DROP NOT NULL');
            DB::statement("ALTER TABLE warehouses ALTER COLUMN type SET DEFAULT 'General'");
        }

        Schema::table('warehouses', function (Blueprint $table) {
            if (!Schema::hasColumn('warehouses', 'warehouse_type_id')) {
                $table->foreignId('warehouse_type_id')->nullable()->after('type')->constrained('warehouse_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('warehouses', 'description')) {
                $table->text('description')->nullable()->after('warehouse_type_id');
            }
            if (!Schema::hasColumn('warehouses', 'address_line_1')) {
                $table->string('address_line_1', 255)->nullable()->after('address');
            }
            if (!Schema::hasColumn('warehouses', 'address_line_2')) {
                $table->string('address_line_2', 255)->nullable()->after('address_line_1');
            }
            if (!Schema::hasColumn('warehouses', 'country')) {
                $table->string('country', 100)->nullable()->default('India')->after('address_line_2');
            }
            if (!Schema::hasColumn('warehouses', 'state_id')) {
                $table->foreignId('state_id')->nullable()->after('country')->constrained('state_master')->nullOnDelete();
            }
            if (!Schema::hasColumn('warehouses', 'city')) {
                $table->string('city', 100)->nullable()->after('state_id');
            }
            if (!Schema::hasColumn('warehouses', 'pincode')) {
                $table->string('pincode', 20)->nullable()->after('city');
            }
            if (!Schema::hasColumn('warehouses', 'contact_person')) {
                $table->string('contact_person', 100)->nullable()->after('pincode');
            }
            if (!Schema::hasColumn('warehouses', 'contact_number')) {
                $table->string('contact_number', 30)->nullable()->after('contact_person');
            }
            if (!Schema::hasColumn('warehouses', 'email')) {
                $table->string('email', 120)->nullable()->after('contact_number');
            }
            if (!Schema::hasColumn('warehouses', 'detailed_location_tracking')) {
                $table->boolean('detailed_location_tracking')->default(false)->after('storage_condition');
            }
            if (!Schema::hasColumn('warehouses', 'storage_configuration_status')) {
                $table->string('storage_configuration_status', 30)->default('Not Configured')->after('detailed_location_tracking');
            }
            if (!Schema::hasColumn('warehouses', 'is_default')) {
                $table->boolean('is_default')->default(false)->after('storage_configuration_status');
            }
            if (!Schema::hasColumn('warehouses', 'remarks')) {
                $table->text('remarks')->nullable()->after('is_default');
            }
            if (!Schema::hasColumn('warehouses', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('status');
            }
            if (!Schema::hasColumn('warehouses', 'updated_by')) {
                $table->unsignedBigInteger('updated_by')->nullable()->after('created_by');
            }
        });

        // Backfill warehouse_type_id, address_line_1, country, state_id from plant if available
        $typesByName = DB::table('warehouse_types')->pluck('id', 'name');
        $plantsById = DB::table('plants')->get()->keyBy('id');
        foreach (DB::table('warehouses')->get() as $wh) {
            $updates = [];
            if (!$wh->warehouse_type_id && $wh->type && isset($typesByName[$wh->type])) {
                $updates['warehouse_type_id'] = $typesByName[$wh->type];
            }
            if (!$wh->address_line_1 && $wh->address) {
                $updates['address_line_1'] = $wh->address;
            }
            if (!$wh->country) {
                $updates['country'] = 'India';
            }
            if (!$wh->state_id && $wh->plant_id && isset($plantsById[$wh->plant_id])) {
                $updates['state_id'] = $plantsById[$wh->plant_id]->state_id ?? null;
            }
            if (!empty($updates)) {
                DB::table('warehouses')->where('id', $wh->id)->update($updates);
            }
        }

        // Ensure single active default warehouse exists if any active warehouse exists
        $hasDefault = DB::table('warehouses')->whereNull('deleted_at')->where('status', 'Active')->where('is_default', true)->exists();
        if (!$hasDefault) {
            $firstActiveId = DB::table('warehouses')->whereNull('deleted_at')->where('status', 'Active')->orderBy('id')->value('id');
            if ($firstActiveId) {
                DB::table('warehouses')->where('id', $firstActiveId)->update(['is_default' => true]);
            }
        }

        if (!Schema::hasTable('warehouse_configuration_histories')) {
            Schema::create('warehouse_configuration_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
                $table->string('configuration_field', 80);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->text('change_reason')->nullable();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamp('changed_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_configuration_histories');
        Schema::dropIfExists('warehouse_types');
    }
};
