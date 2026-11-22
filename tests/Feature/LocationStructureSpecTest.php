<?php

namespace Tests\Feature;

use App\Models\LocationType;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\LocationStructureService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocationStructureSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_calculates_60700_locations_dynamically_and_supports_different_structures(): void
    {
        $whRm = Warehouse::create([
            'code' => 'WH001',
            'name' => 'Raw Material WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();
        $bin = LocationType::where('code', 'BIN')->firstOrFail();
        $pallet = LocationType::where('code', 'PALLET')->firstOrFail();

        $svc = app(LocationStructureService::class);
        $struct = $svc->saveDraft([
            'warehouse_id' => $whRm->id,
            'configuration_name' => 'RM Hierarchy 60700',
            'levels' => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 100, 'location_code_prefix' => 'R', 'number_of_digits' => 3],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 6, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $floor->id, 'hierarchy_sequence' => 3, 'number_of_children' => 20, 'location_code_prefix' => 'B', 'number_of_digits' => 3],
                ['location_type_id' => $pallet->id, 'parent_location_type_id' => $bin->id, 'hierarchy_sequence' => 4, 'number_of_children' => 4, 'location_code_prefix' => 'P', 'number_of_digits' => 3],
            ],
        ], null, $this->admin);

        // 100 + 600 + 12000 + 48000 = 60,700
        $this->assertEquals(4, $struct->total_levels);
        $this->assertEquals(60700, $struct->expected_location_count);
        $this->assertEquals('Draft', $whRm->fresh()->storage_configuration_status);

        $preview = $svc->buildPreviewSummary($struct);
        $this->assertTrue($preview['large_scale_warning']);
        $this->assertEquals('WH001-R001-F01-B001-P001', $preview['levels'][3]['sample_first_code']);
        $this->assertEquals('WH001-R001-F01-B001-P004', $preview['levels'][3]['sample_last_code']);

        // Activate and check warehouse sync & versioning lock
        $active = $svc->activate($struct, $this->admin);
        $this->assertEquals('Active', $active->status);
        $this->assertEquals('Configured', $whRm->fresh()->storage_configuration_status);

        // Create new version V2
        $v2 = $svc->createNewVersion($active, $this->admin);
        $this->assertEquals(2, $v2->version_number);
        $this->assertEquals('Draft', $v2->status);
        $this->assertEquals('Active', $active->fresh()->status);

        // Different warehouse with different hierarchy (Warehouse -> Section -> Rack -> Bin)
        $whCh = Warehouse::create([
            'code' => 'WH-CH-SPEC',
            'name' => 'Chemical WH',
            'type' => 'Chemical',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);
        $section = LocationType::where('code', 'SECTION')->firstOrFail();
        $chStruct = $svc->saveDraft([
            'warehouse_id' => $whCh->id,
            'configuration_name' => 'Chemical Layout',
            'levels' => [
                ['location_type_id' => $section->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 10, 'location_code_prefix' => 'S', 'number_of_digits' => 2],
                ['location_type_id' => $rack->id, 'parent_location_type_id' => $section->id, 'hierarchy_sequence' => 2, 'number_of_children' => 15, 'location_code_prefix' => 'R', 'number_of_digits' => 2],
                ['location_type_id' => $bin->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 3, 'number_of_children' => 20, 'location_code_prefix' => 'B', 'number_of_digits' => 2],
            ],
        ], null, $this->admin);
        $this->assertEquals(3160, $chStruct->expected_location_count);
    }

    public function test_blocks_disabled_tracking_warehouse_zero_children_and_terminal_parent(): void
    {
        $whNoTrack = Warehouse::create([
            'code' => 'WH-NOTRK-' . uniqid(),
            'name' => 'General No Tracking',
            'type' => 'General',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $pallet = LocationType::where('code', 'PALLET')->firstOrFail(); // can_have_children = false
        $svc = app(LocationStructureService::class);

        try {
            $svc->saveDraft([
                'warehouse_id' => $whNoTrack->id,
                'configuration_name' => 'Should Fail',
                'levels' => [
                    ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 5, 'location_code_prefix' => 'R'],
                ],
            ], null, $this->admin);
            $this->fail('Expected ValidationException when Detailed Location Tracking is disabled');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warehouse_id', $e->errors());
        }

        $whTrack = Warehouse::create([
            'code' => 'WH-TRK-' . uniqid(),
            'name' => 'Tracked WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        // Zero children blocked
        try {
            $svc->saveDraft([
                'warehouse_id' => $whTrack->id,
                'configuration_name' => 'Zero Children',
                'levels' => [
                    ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 0, 'location_code_prefix' => 'R'],
                ],
            ], null, $this->admin);
            $this->fail('Expected ValidationException for zero child count');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('levels.0.number_of_children', $e->errors());
        }

        // Terminal parent blocked
        try {
            $svc->saveDraft([
                'warehouse_id' => $whTrack->id,
                'configuration_name' => 'Terminal Parent',
                'levels' => [
                    ['location_type_id' => $pallet->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 2, 'location_code_prefix' => 'P'],
                    ['location_type_id' => $rack->id, 'parent_location_type_id' => $pallet->id, 'hierarchy_sequence' => 2, 'number_of_children' => 2, 'location_code_prefix' => 'R'],
                ],
            ], null, $this->admin);
            $this->fail('Expected ValidationException for terminal parent');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('levels.1.parent_location_type_id', $e->errors());
        }
    }
}
