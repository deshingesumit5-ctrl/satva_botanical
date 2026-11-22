<?php

namespace Tests\Feature;

use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BulkLocationGenerationService;
use App\Services\LocationStructureService;
use App\Services\PermissionService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StorageLocationManagementSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_dashboard_lazy_tree_manual_creation_edit_protections_and_deactivation_guards(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-SLM-' . substr(uniqid(), -4),
            'name' => 'SLM Warehouse',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();

        $structSvc = app(LocationStructureService::class);
        $struct = $structSvc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'SLM Layout',
            'levels' => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 2, 'location_code_prefix' => 'R', 'number_of_digits' => 2, 'allow_inventory_storage' => 0],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 3, 'location_code_prefix' => 'B', 'number_of_digits' => 2, 'allow_inventory_storage' => 1],
            ],
        ], null, $this->admin);
        $struct = $structSvc->activate($struct, $this->admin);

        $bulkSvc = app(BulkLocationGenerationService::class);
        $log = $bulkSvc->createPreview(['warehouse_id' => $wh->id, 'structure_id' => $struct->id, 'generation_type' => 'Initial'], $this->admin);
        $bulkSvc->startGeneration($log);

        // Index dashboard + list view
        $resIndex = $this->actingAs($this->admin)->get(route('masters.locations.index', ['warehouse_id' => $wh->id]));
        $resIndex->assertStatus(200)->assertSee('Rack:')->assertSee('Bin:');

        // Lazy tree nodes endpoint loads only roots (2 racks), then children (3 bins) on demand
        $resRoots = $this->actingAs($this->admin)->getJson(route('masters.locations.tree-nodes', ['warehouse_id' => $wh->id]));
        $resRoots->assertStatus(200)->assertJsonCount(2, 'nodes');
        $rackId = $resRoots->json('nodes.0.id');

        $resKids = $this->actingAs($this->admin)->getJson(route('masters.locations.tree-nodes', ['warehouse_id' => $wh->id, 'parent_id' => $rackId]));
        $resKids->assertStatus(200)->assertJsonCount(3, 'nodes');
        $binId = $resKids->json('nodes.0.id');

        // Manual child location creation under Rack
        $resManual = $this->actingAs($this->admin)->post(route('masters.locations.store'), [
            'warehouse_id'         => $wh->id,
            'location_type_id'     => $bin->id,
            'parent_location_id'   => $rackId,
            'name'                 => 'Manual Extra Bin',
            'is_inventory_storage' => '1',
            'status'               => 'Active',
        ]);
        $resManual->assertRedirect();
        $this->assertDatabaseHas('storage_locations', [
            'warehouse_id'       => $wh->id,
            'parent_location_id' => $rackId,
            'name'               => 'Manual Extra Bin',
            'creation_type'      => 'Manual',
        ]);

        // Prevent changing Parent Location on normal Edit
        $binLoc = StorageLocation::findOrFail($binId);
        $resBadParentEdit = $this->actingAs($this->admin)->put(route('masters.locations.update', $binLoc), [
            'location_code'      => $binLoc->location_code,
            'name'               => 'Updated Bin Name',
            'parent_location_id' => $binId, // different from $rackId
            'status'             => 'Active',
        ]);
        $resBadParentEdit->assertSessionHasErrors('parent_location_id');

        // Post stock at Bin -> deactivation must be blocked!
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code'   => 'MAT-SLM-' . uniqid(),
            'name'            => 'SLM Material',
            'category_id'     => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id'     => $uom->id,
            'material_status' => Material::STATUS_FINALIZED,
            'status'          => 'Active',
        ]);
        app(StockService::class)->inward([
            'material_id'         => $mat->id,
            'lot_number'          => 'LOT-SLM-' . uniqid(),
            'warehouse_id'        => $wh->id,
            'storage_location_id' => $binLoc->id,
            'quantity'            => 15,
            'unit_cost'           => 50,
            'reference_type'      => 'opening',
            'source_type'         => 'OPENING_STOCK',
            'created_by'          => $this->admin->id,
        ]);

        $resDeactOccupied = $this->actingAs($this->admin)->post(route('masters.locations.toggle-status', $binLoc), [
            'deactivation_reason' => 'Trying to deactivate occupied bin',
        ]);
        $resDeactOccupied->assertSessionHas('error');
        $this->assertEquals('Active', $binLoc->fresh()->status);

        // Parent Rack has active children -> direct deactivation without cascade blocked
        $rackLoc = StorageLocation::findOrFail($rackId);
        $resDeactParent = $this->actingAs($this->admin)->post(route('masters.locations.toggle-status', $rackLoc), [
            'deactivation_reason' => 'Trying to deactivate parent',
        ]);
        $resDeactParent->assertSessionHas('error');
        $this->assertEquals('Active', $rackLoc->fresh()->status);

        // CSV Export works cleanly
        $this->actingAs($this->admin)->get(route('masters.locations.export-csv', ['warehouse_id' => $wh->id]))
            ->assertStatus(200);
    }
}
