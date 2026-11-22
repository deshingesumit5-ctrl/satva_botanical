<?php

namespace Database\Seeders;

use App\Models\MaterialCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MaterialCategorySeeder extends Seeder
{
    public function run(): void
    {
        // Note: "As Required" in the specification means the category permits the role
        // and individual materials decide, so "As Required" flags are seeded as true.
        $categories = [
            [
                'code'                              => 'RM',
                'name'                              => 'Raw Material',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => false,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'CHEM',
                'name'                              => 'Chemicals',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => false,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'SOL',
                'name'                              => 'Solvents',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'WATER',
                'name'                              => 'Water / Utility Materials',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => false,
                'inventory_applicable'              => true,
                'sales_applicable'                  => false,
                'qc_applicable'                     => false,
            ],
            [
                'code'                              => 'CONS',
                'name'                              => 'Consumables',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => false,
                'inventory_applicable'              => true,
                'sales_applicable'                  => false,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'PACK',
                'name'                              => 'Packaging Materials',
                'purchase_applicable'               => true,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => false,
                'inventory_applicable'              => true,
                'sales_applicable'                  => false,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'WIP',
                'name'                              => 'Intermediate / WIP',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'REC',
                'name'                              => 'Recovered Materials',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'BYP',
                'name'                              => 'Byproducts',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'SPENT',
                'name'                              => 'Spent Materials',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'WASTE',
                'name'                              => 'Waste Materials',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => true,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
            [
                'code'                              => 'FG',
                'name'                              => 'Finished Goods',
                'purchase_applicable'               => false,
                'production_consumption_applicable' => false,
                'production_output_applicable'      => true,
                'inventory_applicable'              => true,
                'sales_applicable'                  => true,
                'qc_applicable'                     => true,
            ],
        ];

        $codeToId = [];

        foreach ($categories as $data) {
            $existing = MaterialCategory::withTrashed()
                ->whereRaw('LOWER(code) = ?', [mb_strtolower($data['code'])])
                ->first();

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $codeToId[$data['code']] = $existing->id;
                continue;
            }

            $created = MaterialCategory::create([
                'name'                              => $data['name'],
                'code'                              => $data['code'],
                'parent_id'                         => null,
                'default_uom_id'                    => null,
                'purchase_applicable'               => $data['purchase_applicable'],
                'production_consumption_applicable' => $data['production_consumption_applicable'],
                'production_output_applicable'      => $data['production_output_applicable'],
                'inventory_applicable'              => $data['inventory_applicable'],
                'sales_applicable'                  => $data['sales_applicable'],
                'qc_applicable'                     => $data['qc_applicable'],
                'status'                            => 'Active',
            ]);

            $codeToId[$data['code']] = $created->id;
        }

        // Map existing materials.material_category -> materials.category_id where still null
        if (Schema::hasTable('materials') && Schema::hasColumn('materials', 'category_id')) {
            $legacyMap = [
                'Raw'          => $codeToId['RM'] ?? null,
                'Raw Material' => $codeToId['RM'] ?? null,
                'Chemical'     => $codeToId['CHEM'] ?? null,
                'Chemicals'    => $codeToId['CHEM'] ?? null,
                'Solvent'      => $codeToId['SOL'] ?? null,
                'Solvents'     => $codeToId['SOL'] ?? null,
                'Water'        => $codeToId['WATER'] ?? null,
                'Consumable'   => $codeToId['CONS'] ?? null,
                'Consumables'  => $codeToId['CONS'] ?? null,
                'Packing'      => $codeToId['PACK'] ?? null,
                'Packaging'    => $codeToId['PACK'] ?? null,
            ];

            $materials = DB::table('materials')->whereNull('category_id')->get(['id', 'material_category']);
            foreach ($materials as $mat) {
                $catId = $legacyMap[(string) $mat->material_category] ?? ($codeToId['RM'] ?? null);
                if ($catId) {
                    DB::table('materials')->where('id', $mat->id)->update(['category_id' => $catId]);
                }
            }
        }
    }
}
