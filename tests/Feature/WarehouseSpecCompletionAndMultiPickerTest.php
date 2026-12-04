<?php

namespace Tests\Feature;

use App\Models\InventoryLocationBalance;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialInitialStock;
use App\Models\MaterialInitialStockDetail;
use App\Models\StateMaster;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseConfigurationHistory;
use App\Models\WarehouseLocationStructure;
use App\Models\WarehouseType;
use App\Services\LocationStructureService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WarehouseSpecCompletionAndMultiPickerTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_warehouse_modal_fields_next_code_mandatory_address_and_edit_guards(): void
    {
        $state = StateMaster::active()->firstOrFail();
        $rmType = WarehouseType::where('name', 'Raw Material')->firstOrFail();
        $chType = WarehouseType::where('name', 'Chemical')->firstOrFail();
        $slType = WarehouseType::where('name', 'Solvent')->firstOrFail();

        // 1. Create form shows Warehouse ID Auto-generated and data-prefix on Warehouse Type options
        $createRes = $this->get(route('masters.warehouses.create'));
        $createRes->assertStatus(200)
            ->assertSee('Warehouse ID')
            ->assertSee('Auto-generated')
            ->assertSee('data-prefix="WH-RM-"', false)
            ->assertSee('data-prefix="WH-CH-"', false)
            ->assertSee('data-prefix="WH-SL-"', false);

        // 2. Lightweight next-code endpoint generates type-prefixed codes
        $this->getJson(route('masters.warehouses.next-code', ['warehouse_type_id' => $rmType->id]))
            ->assertOk()
            ->assertJsonPath('prefix', 'WH-RM-');
        $this->getJson(route('masters.warehouses.next-code', ['warehouse_type_id' => $chType->id]))
            ->assertOk()
            ->assertJsonPath('prefix', 'WH-CH-');
        $this->getJson(route('masters.warehouses.next-code', ['type' => 'Solvent']))
            ->assertOk()
            ->assertJsonPath('prefix', 'WH-SL-');

        // 3. Server-side validation enforces mandatory address_line_1, country, state_id, city on store
        $invalidStore = $this->postJson(route('masters.warehouses.store'), [
            'name'              => 'Incomplete Warehouse',
            'warehouse_type_id' => $rmType->id,
            'status'            => 'Active',
        ]);
        $invalidStore->assertStatus(422)
            ->assertJsonValidationErrors(['address_line_1', 'country', 'state_id', 'city']);

        // 4. Create valid warehouse and test edit form + change_reason logging + tracking guard
        $whCode = 'WH-SPEC-' . substr(uniqid(), -4);
        $this->postJson(route('masters.warehouses.store'), [
            'code'                       => $whCode,
            'name'                       => 'Spec Complete Warehouse',
            'warehouse_type_id'          => $rmType->id,
            'description'                => 'Main botanical RM store',
            'address_line_1'             => 'Plot 21, MIDC Bhosari',
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'Pune',
            'detailed_location_tracking' => '1',
            'remarks'                    => 'Inspect temperature daily',
            'status'                     => 'Active',
        ])->assertOk()->assertJson(['success' => true]);

        $wh = Warehouse::where('code', $whCode)->firstOrFail();

        // Update missing mandatory address fails on server
        $this->putJson(route('masters.warehouses.update', $wh), [
            'code'              => $wh->code,
            'name'              => $wh->name,
            'warehouse_type_id' => $rmType->id,
            'status'            => 'Active',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['address_line_1', 'country', 'state_id', 'city']);

        // Update with change_reason logs in WarehouseConfigurationHistory
        $this->putJson(route('masters.warehouses.update', $wh), [
            'code'                       => $whCode . 'X',
            'name'                       => $wh->name,
            'warehouse_type_id'          => $rmType->id,
            'address_line_1'             => $wh->address_line_1,
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'Pune',
            'detailed_location_tracking' => '1',
            'is_default'                 => '1',
            'status'                     => 'Active',
            'change_reason'              => 'Standardized code & promoted to default',
        ])->assertOk();

        $this->assertDatabaseHas('warehouse_configuration_histories', [
            'warehouse_id'        => $wh->id,
            'configuration_field' => 'code',
            'change_reason'       => 'Standardized code & promoted to default',
        ]);

        // Add active storage location -> edit view displays inline guard preventing disabling tracking
        StorageLocation::create([
            'warehouse_id'  => $wh->id,
            'location_code' => $wh->code . '-R01',
            'name'          => 'Rack 1',
            'status'        => 'Active',
        ]);

        $editRes = $this->get(route('masters.warehouses.edit', $wh));
        $editRes->assertOk()
            ->assertSee('#' . $wh->id)
            ->assertSee('Cannot disable directly:')
            ->assertSee('id="whChangeReasonWrap"', false);
    }

    public function test_warehouse_index_filters_columns_sorting_toggle_and_show_hierarchy(): void
    {
        $state = StateMaster::active()->firstOrFail();
        $wh = Warehouse::create([
            'code'                       => 'WH-SHW-' . substr(uniqid(), -4),
            'name'                       => 'Showcase Botanical Warehouse',
            'type'                       => 'Raw Material',
            'description'                => 'Detailed botanical description text',
            'remarks'                    => 'Detailed operational remarks text',
            'address_line_1'             => 'Sector 5, Chakan',
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'NashikUniqueCity',
            'detailed_location_tracking' => true,
            'is_default'                 => false,
            'status'                     => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();
        $svc = app(LocationStructureService::class);
        $struct = $svc->saveDraft([
            'warehouse_id'       => $wh->id,
            'configuration_name' => 'Show Hierarchy Config',
            'levels'             => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 2, 'location_code_prefix' => 'R', 'number_of_digits' => 2],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 3, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
            ],
        ], null, $this->admin);
        $svc->activate($struct, $this->admin);

        // Index exposes City, Config Status, Default filters, separate City/State, Created Date, sortable headers & toggle-status
        $indexRes = $this->get(route('masters.warehouses.index', [
            'city'                         => 'NashikUniqueCity',
            'storage_configuration_status' => 'Configured',
            'is_default'                   => '0',
            'sort'                         => 'city',
            'dir'                          => 'asc',
        ]));
        $indexRes->assertOk()
            ->assertSee('name="city"', false)
            ->assertSee('name="storage_configuration_status"', false)
            ->assertSee('name="is_default"', false)
            ->assertSee('Created Date')
            ->assertSee($wh->code)
            ->assertSee('NashikUniqueCity')
            ->assertSee($state->state_name)
            ->assertSee(route('masters.warehouses.toggle-status', $wh), false);

        // Show page displays Description, Remarks, active WarehouseLocationStructure & hierarchy summary
        $showRes = $this->get(route('masters.warehouses.show', $wh));
        $showRes->assertOk()
            ->assertSee('Detailed botanical description text')
            ->assertSee('Detailed operational remarks text')
            ->assertSee('Show Hierarchy Config')
            ->assertSee('V1 (Active)')
            ->assertSee($rack->name . ' → ' . $floor->name);
    }

    public function test_location_structure_multi_warehouse_create_material_pivot_and_multi_warehouse_filters(): void
    {
        $state = StateMaster::active()->firstOrFail();
        $wh1 = Warehouse::create([
            'code'                       => 'WH-M1-' . substr(uniqid(), -4),
            'name'                       => 'Multi One Warehouse',
            'type'                       => 'Raw Material',
            'address_line_1'             => 'Plot A',
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'Pune',
            'detailed_location_tracking' => true,
            'status'                     => 'Active',
        ]);
        $wh2 = Warehouse::create([
            'code'                       => 'WH-M2-' . substr(uniqid(), -4),
            'name'                       => 'Multi Two Warehouse',
            'type'                       => 'Chemical',
            'address_line_1'             => 'Plot B',
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'Pune',
            'detailed_location_tracking' => true,
            'status'                     => 'Active',
        ]);
        $wh3 = Warehouse::create([
            'code'                       => 'WH-M3-' . substr(uniqid(), -4),
            'name'                       => 'Multi Three Warehouse',
            'type'                       => 'General',
            'address_line_1'             => 'Plot C',
            'country'                    => 'India',
            'state_id'                   => $state->id,
            'city'                       => 'Pune',
            'detailed_location_tracking' => false,
            'status'                     => 'Active',
        ]);

        // 1. Location Structure Create renders multi-warehouse picker (only detailed tracking = true warehouses)
        $lsCreate = $this->get(route('masters.location-structures.create'));
        $lsCreate->assertOk()
            ->assertSee('name="warehouse_ids[]"', false)
            ->assertSee($wh1->code)
            ->assertSee($wh2->code)
            ->assertDontSee($wh3->code);

        // Validation requires at least 1 warehouse
        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $this->postJson(route('masters.location-structures.store'), [
            'warehouse_ids'      => [],
            'configuration_name' => 'No WH Test',
            'levels'             => [[
                'location_type_id'        => $rack->id,
                'parent_location_type_id' => '',
                'hierarchy_sequence'      => 1,
                'number_of_children'      => 2,
                'location_code_prefix'    => 'R',
                'numbering_format'        => 'NUMERIC_PADDED',
                'starting_number'         => 1,
                'number_of_digits'        => 2,
                'separator'               => '-',
                'allow_inventory_storage' => 1,
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['warehouse_ids']);

        // Store & activate structure for BOTH wh1 and wh2 in one submission
        $this->postJson(route('masters.location-structures.store'), [
            'warehouse_ids'      => [$wh1->id, $wh2->id],
            'configuration_name' => 'Shared Multi WH Rack Layout',
            'save_action'        => 'activate',
            'levels'             => [[
                'location_type_id'        => $rack->id,
                'parent_location_type_id' => '',
                'hierarchy_sequence'      => 1,
                'number_of_children'      => 3,
                'location_code_prefix'    => 'R',
                'numbering_format'        => 'NUMERIC_PADDED',
                'starting_number'         => 1,
                'number_of_digits'        => 2,
                'separator'               => '-',
                'allow_inventory_storage' => 1,
            ]],
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('warehouse_location_structures', [
            'warehouse_id'       => $wh1->id,
            'configuration_name' => 'Shared Multi WH Rack Layout',
            'status'             => 'Active',
        ]);
        $this->assertDatabaseHas('warehouse_location_structures', [
            'warehouse_id'       => $wh2->id,
            'configuration_name' => 'Shared Multi WH Rack Layout',
            'status'             => 'Active',
        ]);

        // 2. Material Master eligible warehouses pivot sync
        $rmCat = MaterialCategory::firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();

        $matCreate = $this->get(route('masters.materials.create'));
        $matCreate->assertOk()
            ->assertSee('Eligible / Allowed Warehouses')
            ->assertSee('name="warehouse_ids[]"', false);

        $this->postJson(route('masters.materials.store'), [
            'save_action'   => 'finalize',
            'material_code' => 'MAT-MW-' . substr(uniqid(), -4),
            'name'          => 'Multi Warehouse Material ' . uniqid(),
            'category_id'   => $rmCat->id,
            'material_type' => 'Solid',
            'base_uom_id'   => $uom->id,
            'warehouse_ids' => [$wh1->id, $wh3->id],
        ])->assertOk()->assertJson(['success' => true]);

        $material = Material::where('name', 'like', 'Multi Warehouse Material %')->latest('id')->firstOrFail();
        $this->assertEqualsCanonicalizing([$wh1->id, $wh3->id], $material->warehouses()->pluck('warehouses.id')->all());

        // Clearing via has_warehouse_ids=1 with no warehouse_ids empties pivot
        $this->putJson(route('masters.materials.update', $material), [
            'name'              => $material->name,
            'category_id'       => $rmCat->id,
            'material_type'     => 'Solid',
            'has_warehouse_ids' => '1',
        ])->assertOk();
        $this->assertCount(0, $material->fresh()->warehouses);

        // 3. Multi-warehouse filtering across all 5 list/report routes (both warehouse_ids[] and single warehouse_id)
        $loc1 = StorageLocation::create([
            'warehouse_id'  => $wh1->id,
            'location_code' => $wh1->code . '-L1',
            'name'          => 'Filter Loc 1',
            'status'        => 'Active',
        ]);
        $loc2 = StorageLocation::create([
            'warehouse_id'  => $wh2->id,
            'location_code' => $wh2->code . '-L2',
            'name'          => 'Filter Loc 2',
            'status'        => 'Active',
        ]);
        $loc3 = StorageLocation::create([
            'warehouse_id'  => $wh3->id,
            'location_code' => $wh3->code . '-L3',
            'name'          => 'Filter Loc 3',
            'status'        => 'Active',
        ]);

        // Location Structures filter
        $this->get(route('masters.location-structures.index', ['warehouse_ids' => [$wh1->id, $wh2->id]]))
            ->assertOk()
            ->assertSee($wh1->code)
            ->assertSee($wh2->code);
        $this->get(route('masters.location-structures.index', ['warehouse_id' => $wh1->id]))
            ->assertOk()
            ->assertSee($wh1->code);

        // Bulk Locations filter
        $log1 = LocationGenerationLog::create([
            'generation_code'       => 'GEN-M1-' . substr(uniqid(), -4),
            'warehouse_id'          => $wh1->id,
            'structure_id'          => WarehouseLocationStructure::where('warehouse_id', $wh1->id)->value('id'),
            'configuration_version' => 1,
            'generation_type'       => 'Initial',
            'generation_scope'      => 'Full Configuration',
            'status'                => 'Preview',
        ]);
        $log3 = LocationGenerationLog::create([
            'generation_code'       => 'GEN-M3-' . substr(uniqid(), -4),
            'warehouse_id'          => $wh3->id,
            'structure_id'          => WarehouseLocationStructure::where('warehouse_id', $wh1->id)->value('id'),
            'configuration_version' => 1,
            'generation_type'       => 'Initial',
            'generation_scope'      => 'Full Configuration',
            'status'                => 'Preview',
        ]);

        $this->get(route('masters.bulk-locations.index', ['warehouse_ids' => [$wh1->id]]))
            ->assertOk()
            ->assertSee($log1->generation_code)
            ->assertDontSee($log3->generation_code);

        // Storage Locations filter
        $this->get(route('masters.locations.index', ['warehouse_ids' => [$wh1->id, $wh2->id]]))
            ->assertOk()
            ->assertSee($loc1->location_code)
            ->assertSee($loc2->location_code)
            ->assertDontSee($loc3->location_code);
        $this->get(route('masters.locations.index', ['warehouse_id' => $wh2->id]))
            ->assertOk()
            ->assertSee($loc2->location_code)
            ->assertDontSee($loc1->location_code);

        // Initial Stock Report filter
        $initStock = MaterialInitialStock::create([
            'material_id'            => $material->id,
            'initial_stock_date'     => now()->toDateString(),
            'total_initial_quantity' => 30,
            'uom_id'                 => $uom->id,
            'posting_status'         => 'Posted',
            'source_type'            => 'OPENING_STOCK',
        ]);
        $lotW1 = 'LOT-IS-W1-' . substr(uniqid(), -4);
        $lotW3 = 'LOT-IS-W3-' . substr(uniqid(), -4);
        MaterialInitialStockDetail::create([
            'initial_stock_id' => $initStock->id,
            'lot_number'       => $lotW1,
            'warehouse_id'     => $wh1->id,
            'quantity'         => 10,
            'uom_id'           => $uom->id,
        ]);
        MaterialInitialStockDetail::create([
            'initial_stock_id' => $initStock->id,
            'lot_number'       => $lotW3,
            'warehouse_id'     => $wh3->id,
            'quantity'         => 20,
            'uom_id'           => $uom->id,
        ]);

        $this->get(route('masters.materials.initial-stock-report', ['warehouse_ids' => [$wh1->id]]))
            ->assertOk()
            ->assertSee($lotW1)
            ->assertDontSee($lotW3);

        // Inventory Location Mapping filter & locations AJAX endpoint
        $this->get(route('inventory.location-mapping.index', ['warehouse_ids' => [$wh1->id, $wh2->id]]))
            ->assertOk()
            ->assertSee('name="warehouse_ids[]"', false);

        $ajaxLocs = $this->getJson(route('inventory.location-mapping.locations', ['warehouse_ids' => [$wh1->id, $wh2->id]]))
            ->assertOk();
        $returnedLocIds = collect($ajaxLocs->json('locations'))->pluck('id')->all();
        $this->assertContains($loc1->id, $returnedLocIds);
        $this->assertContains($loc2->id, $returnedLocIds);
        $this->assertNotContains($loc3->id, $returnedLocIds);
    }
}
