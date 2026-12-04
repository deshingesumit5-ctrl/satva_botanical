<?php

namespace Tests\Feature;

use App\Models\LocationType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StorageLocation;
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

    public function test_section_5_header_fields_and_section_6_inactive_rows_and_storage_override_guard(): void
    {
        $wh1 = Warehouse::create([
            'code' => 'WH-S5A-' . substr(uniqid(), -4),
            'name' => 'Section 5 Alpha WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);
        $wh2 = Warehouse::create([
            'code' => 'WH-S5B-' . substr(uniqid(), -4),
            'name' => 'Section 5 Beta WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $rack = LocationType::where('code', 'RACK')->firstOrFail(); // allow_inventory_storage = false
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail(); // allow_inventory_storage = false
        $bin = LocationType::where('code', 'BIN')->firstOrFail(); // allow_inventory_storage = true

        // 1. Create view renders Section 5 fields, Section 6 Status dropdown, required Start/Digits, and Hierarchy Tree Preview
        $this->actingAs($this->admin)
            ->get(route('masters.location-structures.create', ['warehouse_ids' => [$wh1->id, $wh2->id]]))
            ->assertOk()
            ->assertSee('Configuration ID')
            ->assertSee('Warehouse Code')
            ->assertSee('Warehouse Name')
            ->assertSee('Configuration Version')
            ->assertSee('Configuration Status')
            ->assertSee($wh1->code . ', ' . $wh2->code)
            ->assertSee($wh1->name . ', ' . $wh2->name)
            ->assertSee('Hierarchy Tree Preview')
            ->assertSee('ls-status', false)
            ->assertSee('<label class="form-label small required mb-1">Start</label>', false)
            ->assertSee('<label class="form-label small required mb-1">Digits</label>', false);

        // warehouseInfo endpoint returns next_version
        $this->actingAs($this->admin)
            ->getJson(route('masters.location-structures.warehouse-info', $wh1))
            ->assertOk()
            ->assertJsonPath('code', $wh1->code)
            ->assertJsonPath('name', $wh1->name)
            ->assertJsonPath('next_version', 1);

        // 2. Inactive level rows are excluded from calculations & parent/code validation, but persisted as Inactive in Draft
        $svc = app(LocationStructureService::class);
        $draft = $svc->saveDraft([
            'warehouse_id'       => $wh1->id,
            'configuration_name' => 'Draft With Inactive Row',
            'levels'             => [
                [
                    'location_type_id'        => $rack->id,
                    'parent_location_type_id' => null,
                    'hierarchy_sequence'      => 1,
                    'number_of_children'      => 5,
                    'location_code_prefix'    => 'R',
                    'number_of_digits'        => 2,
                    'status'                  => 'Active',
                ],
                [
                    // Inactive row: duplicate RACK or 0 children & blank prefix should be ignored in validation and persisted as Inactive
                    'location_type_id'        => $floor->id,
                    'parent_location_type_id' => $rack->id,
                    'hierarchy_sequence'      => 2,
                    'number_of_children'      => 0,
                    'location_code_prefix'    => '',
                    'status'                  => 'Inactive',
                ],
                [
                    'location_type_id'        => $bin->id,
                    'parent_location_type_id' => $rack->id,
                    'hierarchy_sequence'      => 3,
                    'number_of_children'      => 4,
                    'location_code_prefix'    => 'B',
                    'number_of_digits'        => 2,
                    'status'                  => 'Active',
                ],
            ],
        ], null, $this->admin);

        // 5 Racks + 20 Bins = 25 expected, 2 active levels; 3 detail rows persisted (1 Inactive!)
        $this->assertSame(2, (int) $draft->total_levels);
        $this->assertSame(25, (int) $draft->expected_location_count);
        $this->assertCount(3, $draft->details);
        $inactiveDetail = $draft->details->firstWhere('location_type_id', $floor->id);
        $this->assertNotNull($inactiveDetail);
        $this->assertSame('Inactive', $inactiveDetail->status);
        $this->assertSame(0, (int) $inactiveDetail->expected_count);

        // Edit view renders Section 5 stored metadata + Inactive row preserved + Hierarchy Tree Preview
        $this->actingAs($this->admin)
            ->get(route('masters.location-structures.edit', $draft))
            ->assertOk()
            ->assertSee($draft->configuration_code)
            ->assertSee('V' . $draft->version_number)
            ->assertSee('data-can-override-inv="1"', false)
            ->assertSee('value="Inactive" selected', false);

        // 3. Non-override user cannot enable allow_inventory_storage on a disallowed LocationType (RACK)
        $roleNoOverride = Role::create([
            'role_code' => 'ls_no_ovr_' . uniqid(),
            'role_name' => 'LS No Override ' . uniqid(),
            'status'    => 'Active',
        ]);
        $permIds = Permission::whereIn('code', [
            'masters.location_structures.view',
            'masters.location_structures.add',
            'masters.location_structures.edit',
        ])->pluck('id')->all();
        $roleNoOverride->permissions()->sync($permIds);

        $regularUser = User::create([
            'user_id'  => 'USR-LS-' . substr(uniqid(), -4),
            'username' => 'lsuser_' . uniqid(),
            'name'     => 'LS Regular User',
            'email'    => 'lsuser_' . uniqid() . '@example.com',
            'password' => 'Secret@123',
            'role_id'  => $roleNoOverride->id,
            'status'   => 'Active',
        ]);

        // UI renders data-can-override-inv="0"
        $this->actingAs($regularUser)
            ->get(route('masters.location-structures.create'))
            ->assertOk()
            ->assertSee('data-can-override-inv="0"', false);

        // Submitting allow_inventory_storage=1 for RACK without override permission fails validation
        try {
            $svc->saveDraft([
                'warehouse_id'       => $wh2->id,
                'configuration_name' => 'Blocked Override Test',
                'levels'             => [[
                    'location_type_id'        => $rack->id,
                    'parent_location_type_id' => null,
                    'hierarchy_sequence'      => 1,
                    'number_of_children'      => 2,
                    'location_code_prefix'    => 'R',
                    'allow_inventory_storage' => 1,
                    'status'                  => 'Active',
                ]],
            ], null, $regularUser);
            $this->fail('Expected ValidationException when overriding allow_inventory_storage without permission');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('levels.0.allow_inventory_storage', $e->errors());
        }

        // Submitting allow_inventory_storage=0 for RACK without override permission succeeds
        $allowedDraft = $svc->saveDraft([
            'warehouse_id'       => $wh2->id,
            'configuration_name' => 'Locked Storage Test',
            'levels'             => [[
                'location_type_id'        => $rack->id,
                'parent_location_type_id' => null,
                'hierarchy_sequence'      => 1,
                'number_of_children'      => 2,
                'location_code_prefix'    => 'R',
                'allow_inventory_storage' => 0,
                'status'                  => 'Active',
            ]],
        ], null, $regularUser);
        $this->assertFalse((bool) $allowedDraft->details->first()->allow_inventory_storage);
    }

    public function test_section_10_tree_preview_and_section_16_index_filters_sorting_actions_and_show_metadata(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-S16-' . substr(uniqid(), -4),
            'name' => 'Section 16 Showcase WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);
        $rack = LocationType::where('code', 'RACK')->firstOrFail();
        $floor = LocationType::where('code', 'FLOOR')->firstOrFail();

        $svc = app(LocationStructureService::class);
        $v1 = $svc->saveDraft([
            'warehouse_id'       => $wh->id,
            'configuration_name' => 'S16 V1 Structure',
            'effective_from'     => '2026-12-01',
            'remarks'            => 'Initial V1 notes for audit check',
            'levels'             => [
                ['location_type_id' => $rack->id, 'parent_location_type_id' => null, 'hierarchy_sequence' => 1, 'number_of_children' => 10, 'location_code_prefix' => 'R', 'number_of_digits' => 2],
                ['location_type_id' => $floor->id, 'parent_location_type_id' => $rack->id, 'hierarchy_sequence' => 2, 'number_of_children' => 3, 'location_code_prefix' => 'F', 'number_of_digits' => 2],
            ],
        ], null, $this->admin);

        StorageLocation::create([
            'warehouse_id'     => $wh->id,
            'structure_id'     => $v1->id,
            'location_type_id' => $rack->id,
            'location_code'    => $wh->code . '-R01',
            'name'             => 'Rack 01',
            'status'           => 'Active',
        ]);

        // Index filters by version_number, created_date, and sorting
        $today = now()->toDateString();
        $indexRes = $this->actingAs($this->admin)->get(route('masters.location-structures.index', [
            'warehouse_id'   => $wh->id,
            'version_number' => 1,
            'created_date'   => $today,
            'sort'           => 'warehouse_code',
            'dir'            => 'asc',
        ]));
        $indexRes->assertOk()
            ->assertSee('Generated Locations')
            ->assertSee('Created By')
            ->assertSee('Created Date')
            ->assertSee('name="version_number"', false)
            ->assertSee('name="created_date"', false)
            ->assertSee($v1->configuration_code)
            ->assertSee($wh->code)
            ->assertSee($wh->name)
            ->assertSee('title="Confirm"', false)
            ->assertSee('title="Activate"', false)
            ->assertSee('title="View Generation Summary"', false);

        // Quick Confirm and Activate from listing
        $this->actingAs($this->admin)->post(route('masters.location-structures.confirm', $v1), ['return_to' => 'index'])
            ->assertRedirect();
        $this->assertSame('Confirmed', $v1->fresh()->status);

        $this->actingAs($this->admin)->post(route('masters.location-structures.activate', $v1), ['return_to' => 'index'])
            ->assertRedirect();
        $this->assertSame('Active', $v1->fresh()->status);

        // Show page renders Section 5/16 metadata and Section 10 Hierarchy Tree Preview
        $showRes = $this->actingAs($this->admin)->get(route('masters.location-structures.show', $v1->fresh()));
        $showRes->assertOk()
            ->assertSee('Configuration Code')
            ->assertSee('Warehouse Code')
            ->assertSee('Warehouse Name')
            ->assertSee('Effective From')
            ->assertSee('01-12-2026')
            ->assertSee('Initial V1 notes for audit check')
            ->assertSee('Created By / At')
            ->assertSee('Confirmed By / At')
            ->assertSee('Activated By / At')
            ->assertSee('Hierarchy Tree Preview')
            ->assertSee('lsShowTreeBody', false)
            ->assertSee('View Generation Summary');

        // Deactivate quick action from listing
        $this->actingAs($this->admin)->post(route('masters.location-structures.deactivate', $v1), ['return_to' => 'index'])
            ->assertRedirect();
        $this->assertSame('Inactive', $v1->fresh()->status);
    }
}
