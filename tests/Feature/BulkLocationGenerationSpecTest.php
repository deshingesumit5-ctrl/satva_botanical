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
}
