<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('location_types')) {
            Schema::create('location_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('name', 100)->unique();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('parent_location_type_id')->nullable();
                $table->unsignedInteger('hierarchy_sequence')->default(1);
                $table->boolean('can_have_children')->default(true);
                $table->boolean('allow_multiple_children')->default(true);
                $table->boolean('allow_inventory_storage')->default(false);
                $table->string('default_numbering_prefix', 20)->nullable();
                $table->string('default_numbering_format', 30)->default('NUMERIC_PADDED');
                $table->unsignedTinyInteger('default_digits')->default(2);
                $table->string('default_separator', 5)->default('-');
                $table->text('remarks')->nullable();
                $table->enum('status', ['Active', 'Inactive'])->default('Active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->foreign('parent_location_type_id')
                    ->references('id')
                    ->on('location_types')
                    ->nullOnDelete();
                $table->index(['status', 'hierarchy_sequence']);
            });
        }

        // Seed configurable sample location types idempotently (editable/extensible by Admin)
        $now = now();
        $samples = [
            ['code' => 'RACK',         'name' => 'Rack',         'parent_code' => null,    'seq' => 1, 'children' => true,  'multi' => true,  'inv' => false, 'prefix' => 'R',  'digits' => 2],
            ['code' => 'FLOOR',        'name' => 'Floor',        'parent_code' => 'RACK',  'seq' => 2, 'children' => true,  'multi' => true,  'inv' => false, 'prefix' => 'F',  'digits' => 2],
            ['code' => 'BIN',          'name' => 'Bin',          'parent_code' => 'FLOOR', 'seq' => 3, 'children' => true,  'multi' => true,  'inv' => true,  'prefix' => 'B',  'digits' => 2],
            ['code' => 'PALLET',       'name' => 'Pallet',       'parent_code' => 'BIN',   'seq' => 4, 'children' => false, 'multi' => true,  'inv' => true,  'prefix' => 'P',  'digits' => 2],
            ['code' => 'SECTION',      'name' => 'Section',      'parent_code' => null,    'seq' => 1, 'children' => true,  'multi' => true,  'inv' => false, 'prefix' => 'S',  'digits' => 2],
            ['code' => 'TANK',         'name' => 'Tank',         'parent_code' => null,    'seq' => 1, 'children' => true,  'multi' => true,  'inv' => true,  'prefix' => 'T',  'digits' => 2],
            ['code' => 'SHELF',        'name' => 'Shelf',        'parent_code' => 'RACK',  'seq' => 2, 'children' => true,  'multi' => true,  'inv' => true,  'prefix' => 'SH', 'digits' => 2],
            ['code' => 'ZONE',         'name' => 'Zone',         'parent_code' => null,    'seq' => 1, 'children' => true,  'multi' => true,  'inv' => false, 'prefix' => 'Z',  'digits' => 2],
            ['code' => 'AISLE',        'name' => 'Aisle',        'parent_code' => 'ZONE',  'seq' => 2, 'children' => true,  'multi' => true,  'inv' => false, 'prefix' => 'A',  'digits' => 2],
            ['code' => 'STORAGE_AREA', 'name' => 'Storage Area', 'parent_code' => null,    'seq' => 1, 'children' => true,  'multi' => true,  'inv' => true,  'prefix' => 'SA', 'digits' => 2],
        ];

        $idsByCode = DB::table('location_types')->pluck('id', 'code')->all();
        foreach ($samples as $row) {
            if (!isset($idsByCode[$row['code']])) {
                $parentId = $row['parent_code'] ? ($idsByCode[$row['parent_code']] ?? null) : null;
                $id = DB::table('location_types')->insertGetId([
                    'code'                     => $row['code'],
                    'name'                     => $row['name'],
                    'parent_location_type_id'  => $parentId,
                    'hierarchy_sequence'       => $row['seq'],
                    'can_have_children'        => $row['children'],
                    'allow_multiple_children'  => $row['multi'],
                    'allow_inventory_storage'  => $row['inv'],
                    'default_numbering_prefix' => $row['prefix'],
                    'default_numbering_format' => 'NUMERIC_PADDED',
                    'default_digits'           => $row['digits'],
                    'default_separator'        => '-',
                    'status'                   => 'Active',
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ]);
                $idsByCode[$row['code']] = $id;
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('location_types');
    }
};
