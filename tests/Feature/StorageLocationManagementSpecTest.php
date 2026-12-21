<?php

namespace Tests\Feature;

use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StorageLocation;
use App\Models\StorageLocationAudit;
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

        // Index dashboard + list view shows all Section 4.1 indicators and filters
        $resIndex = $this->actingAs($this->admin)->get(route('masters.locations.index', ['warehouse_id' => $wh->id]));
        $resIndex->assertStatus(200)
            ->assertSee('Total Warehouses')
            ->assertSee('Partially Occupied')
            ->assertSee('Non-Inventory Locations')
            ->assertSee('Pending Dependencies')
            ->assertSee('Incremental Add')
            ->assertSee('Rack:')
            ->assertSee('Bin:');

        // Lazy tree nodes endpoint loads only roots (2 racks), then children (3 bins) on demand
        $resRoots = $this->actingAs($this->admin)->getJson(route('masters.locations.tree-nodes', ['warehouse_id' => $wh->id]));
        $resRoots->assertStatus(200)->assertJsonCount(2, 'nodes');
        $rackId = $resRoots->json('nodes.0.id');
        $this->assertNotEmpty($resRoots->json('nodes.0.name'));

        $resKids = $this->actingAs($this->admin)->getJson(route('masters.locations.tree-nodes', ['warehouse_id' => $wh->id, 'parent_id' => $rackId]));
        $resKids->assertStatus(200)->assertJsonCount(3, 'nodes');
        $binId = $resKids->json('nodes.0.id');

        // Tree search endpoint locates a node and returns its ancestor path_ids
        $resTreeSearch = $this->actingAs($this->admin)->getJson(route('masters.locations.tree-search', [
            'warehouse_id' => $wh->id,
            'q' => 'B02',
        ]));
        $resTreeSearch->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, count($resTreeSearch->json('matches')));
        $this->assertContains($rackId, $resTreeSearch->json('matches.0.path_ids'));

        // Next code preview endpoint builds the next sequence under Rack -> Bin
        $nextCodeRes = $this->actingAs($this->admin)->getJson(route('masters.locations.next-code', [
            'warehouse_id'       => $wh->id,
            'location_type_id'   => $bin->id,
            'parent_location_id' => $rackId,
        ]));
        $nextCodeRes->assertStatus(200);
        $nextCode = $nextCodeRes->json('next_code');
        $this->assertStringEndsWith('-B04', $nextCode);

        // Manual child location creation under Rack using generated code
        $resManual = $this->actingAs($this->admin)->post(route('masters.locations.store'), [
            'warehouse_id'         => $wh->id,
            'location_type_id'     => $bin->id,
            'parent_location_id'   => $rackId,
            'location_code'        => $nextCode,
            'name'                 => 'Manual Extra Bin',
            'is_inventory_storage' => '1',
            'status'               => 'Active',
        ]);
        $resManual->assertRedirect();
        $this->assertDatabaseHas('storage_locations', [
            'warehouse_id'       => $wh->id,
            'parent_location_id' => $rackId,
            'location_code'      => $nextCode,
            'name'               => 'Manual Extra Bin',
            'creation_type'      => 'Manual',
        ]);

        // Prevent changing Parent Location or Location Code on normal Edit
        $binLoc = StorageLocation::findOrFail($binId);
        $resBadParentEdit = $this->actingAs($this->admin)->put(route('masters.locations.update', $binLoc), [
            'location_code'      => $binLoc->location_code,
            'name'               => 'Updated Bin Name',
            'parent_location_id' => $binId, // different from $rackId
            'status'             => 'Active',
        ]);
        $resBadParentEdit->assertSessionHasErrors('parent_location_id');

        $resBadCodeEdit = $this->actingAs($this->admin)->put(route('masters.locations.update', $binLoc), [
            'location_code' => 'TAMPERED-CODE',
            'name'          => 'Updated Bin Name',
            'status'        => 'Active',
        ]);
        $resBadCodeEdit->assertSessionHasErrors('location_code');

        // Post stock at Bin -> deactivation must be blocked & capacity cannot be reduced below stock!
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

        // Reducing capacity below activeStockBalance (15) must fail
        $this->actingAs($this->admin)->put(route('masters.locations.update', $binLoc), [
            'name'            => $binLoc->name,
            'capacity'        => 10,
            'capacity_uom_id' => $uom->id,
            'status'          => 'Active',
        ])->assertSessionHasErrors('capacity');

        // Increasing capacity above activeStockBalance (15 -> 30) succeeds and marks location Partially Occupied
        $this->actingAs($this->admin)->put(route('masters.locations.update', $binLoc), [
            'name'            => $binLoc->name,
            'capacity'        => 30,
            'capacity_uom_id' => $uom->id,
            'status'          => 'Active',
        ])->assertRedirect();
        $this->assertEquals('Partially Occupied', $binLoc->fresh()->inventoryStatusLabel());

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

        // Show page displays complete details, child status, lot columns, and audit fields
        $this->actingAs($this->admin)->get(route('masters.locations.show', $binLoc))
            ->assertStatus(200)
            ->assertSee('Partially Occupied')
            ->assertSee($mat->material_code)
            ->assertSee('Incremental Add Children')
            ->assertSee('Reference ID');

        // List filters & sorting (Partially Occupied, is_inventory_storage, created_from/to, sort)
        $this->actingAs($this->admin)->get(route('masters.locations.index', [
            'warehouse_id' => $wh->id,
            'inventory_status' => 'Partially Occupied',
            'is_inventory_storage' => '1',
            'created_from' => now()->toDateString(),
            'created_to' => now()->toDateString(),
            'sort' => 'warehouse_code',
            'dir' => 'asc',
        ]))->assertStatus(200)->assertSee($binLoc->location_code);

        $this->actingAs($this->admin)->get(route('masters.locations.index', [
            'warehouse_id' => $wh->id,
            'inventory_status' => 'Full',
            'sort' => 'location_type',
            'dir' => 'desc',
        ]))->assertStatus(200);

        // CSV Export works cleanly
        $this->actingAs($this->admin)->get(route('masters.locations.export-csv', ['warehouse_id' => $wh->id]))
            ->assertStatus(200);
    }

    public function test_manual_create_and_edit_validations_hierarchy_capacity_uom_and_deactivation_reason(): void
    {
        $whInactive = Warehouse::create([
            'code' => 'WH-INA-' . substr(uniqid(), -4),
            'name' => 'Inactive Test WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Inactive',
        ]);

        $whNoTrack = Warehouse::create([
            'code' => 'WH-NTR-' . substr(uniqid(), -4),
            'name' => 'Non Detailed WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);

        $whActive = Warehouse::create([
            'code' => 'WH-DET-' . substr(uniqid(), -4),
            'name' => 'Detailed Active WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();

        // Create view filters out inactive and non-detailed warehouses and removes unclassified option
        $createRes = $this->actingAs($this->admin)->get(route('masters.locations.create'));
        $createRes->assertStatus(200)
            ->assertSee($whActive->code)
            ->assertDontSee($whInactive->code)
            ->assertDontSee($whNoTrack->code)
            ->assertDontSee('General / Unclassified')
            ->assertSee('data-parent-type-id', false)
            ->assertSee('data-allow-inv', false)
            ->assertSee('Auto-Generate');

        // Store rejects inactive warehouse & non-detailed warehouse
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whInactive->id,
            'location_type_id' => $rack->id,
            'location_code' => 'R-01',
            'name' => 'Rack 01',
            'is_inventory_storage' => '0',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['warehouse_id']);

        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whNoTrack->id,
            'location_type_id' => $rack->id,
            'location_code' => 'R-01',
            'name' => 'Rack 01',
            'is_inventory_storage' => '0',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['warehouse_id']);

        // Store requires location_type_id and location_code
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'name' => 'Missing Type And Code',
            'is_inventory_storage' => '1',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['location_type_id', 'location_code']);

        // Store rejects is_inventory_storage = 1 when LocationType disallows inventory storage (Rack)
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $rack->id,
            'location_code' => $whActive->code . '-R01',
            'name' => 'Rack 01',
            'is_inventory_storage' => '1',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['is_inventory_storage']);

        // Create valid root Rack
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $rack->id,
            'location_code' => $whActive->code . '-R01',
            'name' => 'Rack 01',
            'is_inventory_storage' => '0',
            'status' => 'Active',
        ])->assertStatus(200);
        $rackLoc = StorageLocation::where('warehouse_id', $whActive->id)->where('location_code', $whActive->code . '-R01')->firstOrFail();

        // Store rejects Bin at Root or under Rack when LocationType::parent_location_type_id = FLOOR (no active structure)
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $bin->id,
            'location_code' => $whActive->code . '-B01',
            'name' => 'Orphan Bin',
            'is_inventory_storage' => '1',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['parent_location_id']);

        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $bin->id,
            'parent_location_id' => $rackLoc->id,
            'location_code' => $whActive->code . '-R01-B01',
            'name' => 'Wrong Parent Bin',
            'is_inventory_storage' => '1',
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['parent_location_id']);

        // parentCandidates filters by location_type_id (Floor requires Rack; Bin requires Floor)
        $this->actingAs($this->admin)->getJson(route('masters.locations.parent-candidates', [
            'warehouse' => $whActive->id,
            'location_type_id' => $floor->id,
        ]))->assertStatus(200)
            ->assertJsonPath('requires_parent', true)
            ->assertJsonCount(1, 'parents');

        $this->actingAs($this->admin)->getJson(route('masters.locations.parent-candidates', [
            'warehouse' => $whActive->id,
            'location_type_id' => $bin->id,
        ]))->assertStatus(200)
            ->assertJsonPath('requires_parent', true)
            ->assertJsonCount(0, 'parents');

        // Create valid Floor under Rack
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $floor->id,
            'parent_location_id' => $rackLoc->id,
            'location_code' => $whActive->code . '-R01-F01',
            'name' => 'Floor 01',
            'is_inventory_storage' => '0',
            'status' => 'Active',
        ])->assertStatus(200);
        $floorLoc = StorageLocation::where('warehouse_id', $whActive->id)->where('location_code', $whActive->code . '-R01-F01')->firstOrFail();

        // Capacity UOM is conditionally required when capacity is provided on store()
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $bin->id,
            'parent_location_id' => $floorLoc->id,
            'location_code' => $whActive->code . '-R01-F01-B01',
            'name' => 'Bin 01',
            'is_inventory_storage' => '1',
            'capacity' => 250,
            'status' => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['capacity_uom_id']);

        // Create Bin with valid capacity + UOM
        $this->actingAs($this->admin)->postJson(route('masters.locations.store'), [
            'warehouse_id' => $whActive->id,
            'location_type_id' => $bin->id,
            'parent_location_id' => $floorLoc->id,
            'location_code' => $whActive->code . '-R01-F01-B01',
            'name' => 'Bin 01',
            'is_inventory_storage' => '1',
            'capacity' => 250,
            'capacity_uom_id' => $uom->id,
            'status' => 'Active',
        ])->assertStatus(200);
        $binLoc = StorageLocation::where('warehouse_id', $whActive->id)->where('location_code', $whActive->code . '-R01-F01-B01')->firstOrFail();

        // Edit view renders read-only Location ID, Hierarchy Path, and readonly Location Code
        $this->actingAs($this->admin)->get(route('masters.locations.edit', $binLoc))
            ->assertStatus(200)
            ->assertSee('#' . $binLoc->id)
            ->assertSee($binLoc->full_hierarchy)
            ->assertSee('locDeactivationReasonBox', false)
            ->assertSee('readonly', false);

        // Switching Active -> Inactive in update() requires deactivation_reason
        $this->actingAs($this->admin)->putJson(route('masters.locations.update', $binLoc), [
            'name' => 'Bin 01 Updated',
            'capacity' => 250,
            'capacity_uom_id' => $uom->id,
            'status' => 'Inactive',
        ])->assertStatus(422)->assertJsonValidationErrors(['deactivation_reason']);

        // Valid deactivation via update() writes field-level audit with field_name and reference_id
        $this->actingAs($this->admin)->putJson(route('masters.locations.update', $binLoc), [
            'name' => 'Bin 01 Updated',
            'capacity' => 250,
            'capacity_uom_id' => $uom->id,
            'status' => 'Inactive',
            'deactivation_reason' => 'Maintenance shutdown',
        ])->assertStatus(200);

        $this->assertEquals('Inactive', $binLoc->fresh()->status);
        $this->assertDatabaseHas('storage_location_audits', [
            'storage_location_id' => $binLoc->id,
            'action_type'         => 'Deactivate',
            'field_name'          => 'status',
            'previous_value'      => 'Active',
            'updated_value'       => 'Inactive',
            'reference_id'        => $binLoc->location_code,
        ]);
    }

    public function test_incremental_location_addition_with_generate_descendants_yes_and_no(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-INC-' . substr(uniqid(), -4),
            'name' => 'Incremental Toggle WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();
        $pallet = LocationType::where('code', 'PALLET')->firstOrFail();

        $structSvc = app(LocationStructureService::class);
        $structure = $structSvc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Inc 4-Level Layout',
            'levels' => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 1, 'location_code_prefix' => 'R', 'number_of_digits' => 3],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 1, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $floor->id, 'hierarchy_sequence' => 3, 'number_of_children' => 2, 'location_code_prefix' => 'B', 'number_of_digits' => 3],
                ['location_type_id' => $pallet->id, 'parent_location_type_id' => $bin->id, 'hierarchy_sequence' => 4, 'number_of_children' => 4, 'location_code_prefix' => 'P', 'number_of_digits' => 3, 'allow_inventory_storage' => 1],
            ],
        ], null, $this->admin);
        $structure = $structSvc->activate($structure, $this->admin);

        $bulkSvc = app(BulkLocationGenerationService::class);
        $initLog = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Initial',
        ], $this->admin);
        $bulkSvc->startGeneration($initLog);

        // 1 + 1 + 2 + 8 = 12 initial locations
        $this->assertEquals(12, StorageLocation::where('warehouse_id', $wh->id)->count());

        $floorLoc = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001-F01')->firstOrFail();

        // Prefilled Incremental form URL from show page renders Section 9.1 fields
        $incCreateRes = $this->actingAs($this->admin)->get(route('masters.bulk-locations.create', [
            'warehouse_id' => $wh->id,
            'generation_type' => 'Incremental',
            'target_parent_location_id' => $floorLoc->id,
        ]));
        $incCreateRes->assertStatus(200)
            ->assertSee('Number of Locations')
            ->assertSee('Generate Descendants')
            ->assertSee('Start #');

        // 1) Incremental with Generate Descendants = No (0) creates ONLY 3 Bins (B003..B005) and 0 Pallets
        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id'              => $wh->id,
            'structure_id'              => $structure->id,
            'generation_type'           => 'Incremental',
            'generation_scope'          => 'Selected Parent Location',
            'target_parent_location_id' => $floorLoc->id,
            'target_location_type_id'   => $bin->id,
            'additional_count'          => 3,
            'generate_descendants'      => '0',
            'remarks'                   => 'Bins only expansion',
            'action_mode'               => 'start',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $noDescLog = LocationGenerationLog::where('warehouse_id', $wh->id)->latest('id')->firstOrFail();
        $this->assertFalse($noDescLog->generate_descendants);
        $this->assertEquals(3, $noDescLog->starting_number);
        $this->assertEquals(3, $noDescLog->expected_count);
        $this->assertEquals(3, $noDescLog->generated_count);
        $this->assertEquals(15, StorageLocation::where('warehouse_id', $wh->id)->count());

        $b005 = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001-F01-B005')->firstOrFail();
        $this->assertEquals(0, $b005->children()->count());
        $this->assertDatabaseHas('storage_location_audits', [
            'storage_location_id' => $b005->id,
            'action_type'         => 'Incremental Generate',
            'reference_id'        => $noDescLog->generation_code,
        ]);

        // 2) Incremental with Generate Descendants = Yes (1) creates 2 Bins (B006..B007) + 8 Pallets = 10 locations
        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id'              => $wh->id,
            'structure_id'              => $structure->id,
            'generation_type'           => 'Incremental',
            'generation_scope'          => 'Selected Parent Location',
            'target_parent_location_id' => $floorLoc->id,
            'target_location_type_id'   => $bin->id,
            'additional_count'          => 2,
            'generate_descendants'      => '1',
            'action_mode'               => 'start',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $withDescLog = LocationGenerationLog::where('warehouse_id', $wh->id)->latest('id')->firstOrFail();
        $this->assertTrue($withDescLog->generate_descendants);
        $this->assertEquals(6, $withDescLog->starting_number);
        $this->assertEquals(10, $withDescLog->expected_count);
        $this->assertEquals(10, $withDescLog->generated_count);
        $this->assertEquals(25, StorageLocation::where('warehouse_id', $wh->id)->count());

        $b006 = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001-F01-B006')->firstOrFail();
        $this->assertEquals(4, $b006->children()->count());
    }

    public function test_index_uses_sql_standard_boolean_literals_and_preserves_children_count_on_joined_sorts(): void
    {
        \Illuminate\Support\Facades\DB::enableQueryLog();
        \Illuminate\Support\Facades\DB::flushQueryLog();

        $res = $this->actingAs($this->admin)->get(route('masters.locations.index'));
        $res->assertStatus(200);

        $queries = collect(\Illuminate\Support\Facades\DB::getQueryLog())->pluck('query')->implode("\n");
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertStringNotContainsString('is_inventory_storage = 0', $queries);
        $this->assertStringNotContainsString('is_inventory_storage = 1', $queries);
        $this->assertStringContainsString('is_inventory_storage = FALSE', $queries);
        $this->assertStringContainsString('is_inventory_storage = TRUE', $queries);

        foreach (['warehouse_code', 'warehouse_name', 'location_type'] as $sortCol) {
            $sortRes = $this->actingAs($this->admin)->get(route('masters.locations.index', [
                'sort' => $sortCol,
                'dir'  => 'asc',
            ]));
            $sortRes->assertStatus(200);
            $paginator = $sortRes->viewData('locations');
            if ($paginator->count() > 0) {
                $this->assertNotNull($paginator->first()->children_count);
            }
        }
    }
}
