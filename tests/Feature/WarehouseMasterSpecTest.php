<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Plant;
use App\Models\StateMaster;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseType;
use App\Services\MaterialFinalizationService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WarehouseMasterSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::firstOrFail();
    }

    public function test_configurable_warehouse_type_and_single_active_default_switch(): void
    {
        $state = StateMaster::active()->first();
        $plant = Plant::first();

        // Create a configurable custom Warehouse Type (proving no hardcoded ENUM)
        $typeRes = $this->actingAs($this->admin)->postJson(route('masters.warehouses.types.store'), [
            'name' => 'Cold Botanical Vault',
            'description' => 'Temperature-controlled botanical storage',
        ]);
        $typeRes->assertStatus(200)->assertJsonPath('success', true);
        $customTypeId = $typeRes->json('warehouse_type.id');
        $this->assertDatabaseHas('warehouse_types', ['id' => $customTypeId, 'name' => 'Cold Botanical Vault']);

        // Create WH1 as Default
        $res1 = $this->actingAs($this->admin)->post(route('masters.warehouses.store'), [
            'name' => 'Custom Vault One',
            'warehouse_type_id' => $customTypeId,
            'plant_id' => $plant?->id,
            'address_line_1' => 'Plot 12',
            'country' => 'India',
            'state_id' => $state?->id,
            'city' => 'Ahmedabad',
            'detailed_location_tracking' => '1',
            'is_default' => '1',
            'status' => 'Active',
        ]);
        $res1->assertRedirect(route('masters.warehouses.index'));

        $wh1 = Warehouse::where('name', 'Custom Vault One')->firstOrFail();
        $this->assertTrue($wh1->is_default);
        $this->assertTrue($wh1->detailed_location_tracking);
        $this->assertEquals('Cold Botanical Vault', $wh1->type);
        $this->assertEquals('Not Configured', $wh1->storage_configuration_status);

        // Create WH2 as Default -> must automatically unmark WH1
        $res2 = $this->actingAs($this->admin)->post(route('masters.warehouses.store'), [
            'name' => 'Custom Vault Two',
            'warehouse_type_id' => $customTypeId,
            'address_line_1' => 'Plot 14',
            'country' => 'India',
            'state_id' => $state?->id,
            'city' => 'Surat',
            'detailed_location_tracking' => '0',
            'is_default' => '1',
            'status' => 'Active',
        ]);
        $res2->assertRedirect(route('masters.warehouses.index'));

        $wh1->refresh();
        $wh2 = Warehouse::where('name', 'Custom Vault Two')->firstOrFail();
        $this->assertFalse($wh1->is_default);
        $this->assertTrue($wh2->is_default);
        $this->assertEquals(1, Warehouse::where('status', 'Active')->where('is_default', true)->count());
    }

    public function test_code_lock_and_detailed_location_tracking_disable_guards(): void
    {
        $state = StateMaster::active()->firstOrFail();

        $wh = Warehouse::create([
            'code' => 'WH-GUARD-' . uniqid(),
            'name' => 'Guard Test WH',
            'type' => 'Raw Material',
            'address_line_1' => 'Plot 10, MIDC',
            'country' => 'India',
            'state_id' => $state->id,
            'city' => 'Pune',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);

        $loc = StorageLocation::create([
            'warehouse_id' => $wh->id,
            'location_code' => 'R1-B1-' . uniqid(),
            'name' => 'Rack 1 Bin 1',
            'status' => 'Active',
        ]);

        // Attempt to disable detailed_location_tracking while active storage location exists -> blocked
        $resDisable = $this->actingAs($this->admin)->put(route('masters.warehouses.update', $wh), [
            'code' => $wh->code,
            'name' => $wh->name,
            'type' => 'Raw Material',
            'address_line_1' => $wh->address_line_1,
            'country' => $wh->country,
            'state_id' => $wh->state_id,
            'city' => $wh->city,
            'detailed_location_tracking' => '0',
            'status' => 'Active',
        ]);
        $resDisable->assertSessionHasErrors('detailed_location_tracking');
        $this->assertTrue($wh->fresh()->detailed_location_tracking);

        // Post location-level stock lot while location is Active
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code' => 'MAT-WHG-' . uniqid(),
            'name' => 'WH Guard Mat',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);
        app(StockService::class)->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-WHG-' . uniqid(),
            'warehouse_id' => $wh->id,
            'storage_location_id' => $loc->id,
            'quantity' => 25,
            'unit_cost' => 100,
            'reference_type' => 'opening',
            'source_type' => 'OPENING_STOCK',
            'created_by' => $this->admin->id,
        ]);

        // Attempt to modify warehouse code after transactions exist -> blocked
        $resCode = $this->actingAs($this->admin)->put(route('masters.warehouses.update', $wh), [
            'code' => 'WH-NEW-CODE',
            'name' => $wh->name,
            'type' => 'Raw Material',
            'address_line_1' => $wh->address_line_1,
            'country' => $wh->country,
            'state_id' => $wh->state_id,
            'city' => $wh->city,
            'detailed_location_tracking' => '1',
            'status' => 'Active',
        ]);
        $resCode->assertSessionHasErrors('code');

        // Attempt to deactivate warehouse with physical stock -> blocked
        $resDeact = $this->actingAs($this->admin)->post(route('masters.warehouses.toggle-status', $wh));
        $resDeact->assertSessionHas('error');
        $this->assertEquals('Active', $wh->fresh()->status);
    }

    public function test_draft_material_provisional_warehouse_reference_does_not_create_stock_or_block_deactivation(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-DRFT-' . uniqid(),
            'name' => 'Draft Ref Warehouse',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);

        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::where('code', 'RAW_HERB')->first() ?? MaterialCategory::firstOrFail();

        $draftPayload = [
            'material_code' => 'MAT-WD-' . uniqid(),
            'name' => 'Draft WH Test Material',
            'category_id' => $cat->id,
            'base_uom_id' => $uom->id,
            'initial_stock_available' => '1',
            'initial_stock_date' => now()->toDateString(),
            'initial_stock_rows' => [
                [
                    'lot_number' => 'DRFT-LOT-01',
                    'quantity' => 75,
                    'warehouse_id' => $wh->id,
                    'qc_status' => 'QC Approved',
                ],
            ],
        ];

        $mat = app(MaterialFinalizationService::class)->saveDraft($draftPayload, null, $this->admin);
        $this->assertEquals(Material::STATUS_DRAFT, $mat->material_status);

        // Warehouse show page & inventorySummary must show 0 physical stock, and 1 provisional draft reference
        $summary = $wh->inventorySummary();
        $this->assertEquals(0, $summary['total_materials']);
        $this->assertEquals(0.0, $summary['total_physical_stock']);
        $this->assertCount(1, $wh->getPendingDraftMaterialReferences());

        $showRes = $this->actingAs($this->admin)->get(route('masters.warehouses.show', $wh));
        $showRes->assertStatus(200)->assertSee('Provisional Draft Material References');

        // Provisional Draft Material reference must NOT prevent warehouse deactivation
        $toggleRes = $this->actingAs($this->admin)->post(route('masters.warehouses.toggle-status', $wh));
        $toggleRes->assertSessionHas('success');
        $this->assertEquals('Inactive', $wh->fresh()->status);
    }
}
