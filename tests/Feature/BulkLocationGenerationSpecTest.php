<?php

namespace Tests\Feature;

use App\Models\LocationGenerationError;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\StorageLocation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BulkLocationGenerationService;
use App\Services\LocationStructureService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BulkLocationGenerationSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_bulk_generation_creates_dynamic_hierarchy_prevents_duplicates_and_supports_incremental_and_retry(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-BLK-' . substr(uniqid(), -4),
            'name' => 'Bulk Dynamic Test WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        // Dynamic 3-level hierarchy: Rack (2) -> Floor (3) -> Bin (4) => 2 + 6 + 24 = 32 records
        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();

        $structSvc = app(LocationStructureService::class);
        $structure = $structSvc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Bulk Spec Layout',
            'levels' => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 2, 'location_code_prefix' => 'R', 'number_of_digits' => 3],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 3, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $floor->id, 'hierarchy_sequence' => 3, 'number_of_children' => 4, 'location_code_prefix' => 'B', 'number_of_digits' => 3, 'allow_inventory_storage' => 1],
            ],
        ], null, $this->admin);
        $structure = $structSvc->activate($structure, $this->admin);

        $bulkSvc = app(BulkLocationGenerationService::class);
        $log = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Initial',
        ], $this->admin);
        $this->assertEquals(32, $log->expected_count);
        $this->assertEquals('Preview', $log->status);

        $completedLog = $bulkSvc->startGeneration($log);
        $this->assertEquals('Completed', $completedLog->status);
        $this->assertEquals(32, $completedLog->generated_count);
        $this->assertEquals(0, $completedLog->failed_count);
        $this->assertEquals(32, StorageLocation::where('warehouse_id', $wh->id)->count());

        // Check parent-child linkage and dynamic code naming
        $firstRack = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001')->firstOrFail();
        $firstFloor = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001-F01')->firstOrFail();
        $firstBin = StorageLocation::where('warehouse_id', $wh->id)->where('location_code', $wh->code . '-R001-F01-B001')->firstOrFail();
        $this->assertEquals($firstRack->id, $firstFloor->parent_location_id);
        $this->assertEquals($firstFloor->id, $firstBin->parent_location_id);
        $this->assertTrue((bool) $firstBin->is_inventory_storage);

        // Duplicate Initial generation for same structure must be prevented
        try {
            $bulkSvc->createPreview([
                'warehouse_id' => $wh->id,
                'structure_id' => $structure->id,
                'generation_type' => 'Initial',
            ], $this->admin);
            $this->fail('Expected ValidationException preventing duplicate initial generation');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('generation_type', $e->errors());
        }

        // Incremental Generation under F01: add 5 more Bins (B005..B009) preserving B001..B004
        $incLog = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Incremental',
            'target_parent_location_id' => $firstFloor->id,
            'target_location_type_id' => $bin->id,
            'additional_count' => 5,
        ], $this->admin);
        $this->assertEquals(5, $incLog->expected_count);

        $incDone = $bulkSvc->startGeneration($incLog);
        $this->assertEquals('Completed', $incDone->status);
        $this->assertEquals(5, $incDone->generated_count);
        $this->assertEquals(37, StorageLocation::where('warehouse_id', $wh->id)->count());
        $this->assertDatabaseHas('storage_locations', [
            'warehouse_id' => $wh->id,
            'parent_location_id' => $firstFloor->id,
            'location_code' => $wh->code . '-R001-F01-B009',
            'creation_type' => 'Incremental',
        ]);

        // Retry test: simulate 1 failed error record & retry cleanly
        LocationGenerationError::create([
            'generation_id' => $incDone->id,
            'location_type_id' => $bin->id,
            'parent_location_id' => $firstFloor->id,
            'expected_location_code' => $wh->code . '-R001-F01-B010',
            'location_name' => 'Bin B010',
            'hierarchy_path' => $firstFloor->hierarchy_path . ' > ' . $wh->code . '-R001-F01-B010',
            'is_inventory_storage' => true,
            'error_message' => 'Simulated transient error',
            'resolved' => false,
        ]);
        $retryRes = $bulkSvc->retryFailed($incDone, $this->admin);
        $this->assertEquals(1, $retryRes['resolved']);
        $this->assertDatabaseHas('storage_locations', [
            'warehouse_id' => $wh->id,
            'location_code' => $wh->code . '-R001-F01-B010',
        ]);
    }

    public function test_large_batch_chunked_generation_above_2000_locations(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-LRG-' . substr(uniqid(), -4),
            'name' => 'Large Chunk WH',
            'type' => 'Chemical',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        // 10 Sections * 15 Racks * 20 Bins = 10 + 150 + 3000 = 3,160 rows (spans multiple 1,000-row insert chunks)
        $section = LocationType::where('code', 'SECTION')->firstOrFail();
        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();

        $structSvc = app(LocationStructureService::class);
        $structure = $structSvc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Large 3160 Structure',
            'levels' => [
                ['location_type_id' => $section->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 10, 'location_code_prefix' => 'S', 'number_of_digits' => 2],
                ['location_type_id' => $rack->id, 'parent_location_type_id' => $section->id, 'hierarchy_sequence' => 2, 'number_of_children' => 15, 'location_code_prefix' => 'R', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 3, 'number_of_children' => 20, 'location_code_prefix' => 'B', 'number_of_digits' => 2, 'allow_inventory_storage' => 1],
            ],
        ], null, $this->admin);
        $structure = $structSvc->activate($structure, $this->admin);

        $bulkSvc = app(BulkLocationGenerationService::class);
        $log = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Initial',
        ], $this->admin);
        $done = $bulkSvc->startGeneration($log);

        $this->assertEquals('Completed', $done->status);
        $this->assertEquals(3160, $done->generated_count);
        $this->assertEquals(3160, StorageLocation::where('warehouse_id', $wh->id)->count());
    }

    public function test_bulk_location_modal_fields_warehouse_config_validation_and_recursive_incremental_counts(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-SPEC-' . substr(uniqid(), -4),
            'name' => 'Spec Alignment WH',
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
            'configuration_name' => 'Four Level Spec Layout',
            'levels' => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 1, 'location_code_prefix' => 'R', 'number_of_digits' => 3],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 2, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $floor->id, 'hierarchy_sequence' => 3, 'number_of_children' => 3, 'location_code_prefix' => 'B', 'number_of_digits' => 3],
                ['location_type_id' => $pallet->id, 'parent_location_type_id' => $bin->id, 'hierarchy_sequence' => 4, 'number_of_children' => 4, 'location_code_prefix' => 'P', 'number_of_digits' => 3, 'allow_inventory_storage' => 1],
            ],
        ], null, $this->admin);
        $structure = $structSvc->activate($structure, $this->admin);

        // Create view exposes preview GEN code, Draft badge, all 14 Section 5 fields, and 7 preview columns
        $createRes = $this->actingAs($this->admin)->get(route('masters.bulk-locations.create'));
        $createRes->assertStatus(200)
            ->assertSee('Generation ID')
            ->assertSee('Generation Status')
            ->assertSee('Draft')
            ->assertSee('Warehouse Code')
            ->assertSee('Warehouse Name')
            ->assertSee('Configuration ID')
            ->assertSee('Configuration Name')
            ->assertSee('Configuration Version')
            ->assertSee('Generation Type')
            ->assertSee('Generation Scope')
            ->assertSee('Expected Location Count')
            ->assertSee('Existing Location Count')
            ->assertSee('New Location Count')
            ->assertSee('Generation Preview – Detail Grid')
            ->assertSee('Number of Children per Parent')
            ->assertSee('Expected Total Records')
            ->assertSee('Existing Records')
            ->assertSee('New Records');

        // Modal sizing check in public/js/app.js
        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertMatchesRegularExpression("/path\.startsWith\('\/masters\/bulk-locations'\)[\s\S]{0,120}modal-xl/", $appJs);

        // Validation: generation_scope is required
        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Initial',
        ])->assertStatus(422)->assertJsonValidationErrors(['generation_scope']);

        // Initial generation preview & execution persists expected_count, existing_count, new_count
        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Initial',
            'generation_scope' => 'Full Configuration',
            'action_mode' => 'start',
        ])->assertStatus(200)->assertJson(['success' => true]);

        // 1 Rack + 2 Floors + 6 Bins + 24 Pallets = 33
        $initLog = LocationGenerationLog::where('warehouse_id', $wh->id)->latest('id')->firstOrFail();
        $this->assertEquals('Full Configuration', $initLog->generation_scope);
        $this->assertEquals(33, $initLog->expected_count);
        $this->assertEquals(0, $initLog->existing_count);
        $this->assertEquals(33, $initLog->new_count);
        $this->assertEquals(33, $initLog->generated_count);

        // warehouseConfig includes hierarchy_sequence, per-level existing_count, excludes leaf Pallets from parents, and filters by parent_search
        $cfgRes = $this->actingAs($this->admin)->getJson(route('masters.bulk-locations.warehouse-config', [
            'warehouse' => $wh->id,
            'structure_id' => $structure->id,
        ]));
        $cfgRes->assertStatus(200)
            ->assertJsonPath('selected_structure_id', $structure->id)
            ->assertJsonPath('structures.0.levels.0.hierarchy_sequence', 1)
            ->assertJsonPath('structures.0.levels.0.existing_count', 1)
            ->assertJsonPath('structures.0.levels.1.existing_count', 2)
            ->assertJsonPath('structures.0.levels.2.existing_count', 6)
            ->assertJsonPath('structures.0.levels.3.existing_count', 24);

        // 1 Rack + 2 Floors + 6 Bins = 9 parents (Pallets excluded as leaf type)
        $this->assertCount(9, $cfgRes->json('parents'));

        $searchRes = $this->actingAs($this->admin)->getJson(route('masters.bulk-locations.warehouse-config', [
            'warehouse' => $wh->id,
            'structure_id' => $structure->id,
            'parent_search' => 'F02',
        ]));
        $searchRes->assertStatus(200);
        $this->assertGreaterThanOrEqual(1, count($searchRes->json('parents')));
        $this->assertStringContainsString('F02', $searchRes->json('parents.0.label'));

        // Incremental Selected Parent Location requires target_parent_location_id
        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Incremental',
            'generation_scope' => 'Selected Parent Location',
            'target_location_type_id' => $bin->id,
            'additional_count' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors(['target_parent_location_id']);

        // Incremental under F01: 10 Bins -> 40 Pallets -> 50 Total
        $firstFloor = StorageLocation::where('warehouse_id', $wh->id)
            ->where('location_code', $wh->code . '-R001-F01')
            ->firstOrFail();

        $this->actingAs($this->admin)->postJson(route('masters.bulk-locations.store'), [
            'warehouse_id' => $wh->id,
            'structure_id' => $structure->id,
            'generation_type' => 'Incremental',
            'generation_scope' => 'Selected Parent Location',
            'target_parent_location_id' => $firstFloor->id,
            'target_location_type_id' => $bin->id,
            'additional_count' => 10,
            'action_mode' => 'preview',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $incPreview = LocationGenerationLog::where('warehouse_id', $wh->id)->latest('id')->firstOrFail();
        $this->assertEquals('Selected Parent Location', $incPreview->generation_scope);
        $this->assertEquals(50, $incPreview->expected_count);
        $this->assertEquals(30, $incPreview->existing_count); // 6 existing Bins + 24 existing Pallets
        $this->assertEquals(50, $incPreview->new_count);
        $this->assertEquals(10, $incPreview->level_progress_json[0]['new']);
        $this->assertEquals(40, $incPreview->level_progress_json[1]['new']);

        // Index screen shows new columns, filters, and quick actions
        $indexRes = $this->actingAs($this->admin)->get(route('masters.bulk-locations.index', [
            'warehouse_id' => $wh->id,
            'configuration_version' => 1,
        ]));
        $indexRes->assertStatus(200)
            ->assertSee($wh->code)
            ->assertSee($wh->name)
            ->assertSee('Four Level Spec Layout')
            ->assertSee('Selected Parent Location')
            ->assertSee(route('masters.bulk-locations.start', $incPreview), false)
            ->assertSee(route('masters.locations.index', ['warehouse_id' => $wh->id]), false);

        // Progress endpoint returns new fields; show view exposes live polling for Processing status
        $incPreview->update(['status' => 'Processing', 'started_at' => now()]);
        $this->actingAs($this->admin)->getJson(route('masters.bulk-locations.progress', $incPreview))
            ->assertStatus(200)
            ->assertJsonPath('existing_count', 30)
            ->assertJsonPath('new_count', 50);

        $this->actingAs($this->admin)->get(route('masters.bulk-locations.show', $incPreview))
            ->assertStatus(200)
            ->assertSee('setInterval(pollProgress, 2000)', false);
    }
}
