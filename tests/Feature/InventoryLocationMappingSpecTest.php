<?php

namespace Tests\Feature;

use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MaterialFinalizationService;
use App\Services\PermissionService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryLocationMappingSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_material_draft_vs_atomic_finalization_and_location_eligibility(): void
    {
        $whDetailed = Warehouse::create([
            'code' => 'WH-MAP-' . substr(uniqid(), -4),
            'name' => 'Mapped Detailed WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);

        $binType = LocationType::where('code', 'BIN')->firstOrFail();
        $rackType = LocationType::where('code', 'RACK')->firstOrFail();

        $rackLoc = StorageLocation::create([
            'warehouse_id' => $whDetailed->id,
            'location_type_id' => $rackType->id,
            'location_code' => 'WH-M-R01-' . uniqid(),
            'name' => 'Rack 01',
            'is_inventory_storage' => false, // non-storage parent
            'status' => 'Active',
        ]);

        $binLoc1 = StorageLocation::create([
            'warehouse_id' => $whDetailed->id,
            'location_type_id' => $binType->id,
            'parent_location_id' => $rackLoc->id,
            'location_code' => 'WH-M-R01-B01-' . uniqid(),
            'name' => 'Bin 01',
            'is_inventory_storage' => true,
            'capacity' => 500,
            'status' => 'Active',
        ]);

        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $finSvc = app(MaterialFinalizationService::class);

        // Step 1: Draft with inactive/non-storage location -> allowed as provisional setup, posts ZERO stock
        $draft = $finSvc->saveDraft([
            'material_code' => 'MAT-MAP-' . uniqid(),
            'name' => 'Mapped Herbarium ' . uniqid(),
            'category_id' => $cat->id,
            'base_uom_id' => $uom->id,
            'qc_required' => true,
            'initial_stock_available' => true,
            'initial_stock_date' => now()->toDateString(),
            'initial_stock_rows' => [[
                'lot_number' => 'LOT-INIT-1',
                'quantity' => 250,
                'warehouse_id' => $whDetailed->id,
                'storage_location_id' => $rackLoc->id, // Non-storage parent! Should block ON finalization!
                'qc_status' => 'QC Pending',
            ]],
        ], null, $this->admin);

        $this->assertEquals(0, StockLot::where('material_id', $draft->id)->count());
        $this->assertEquals(0, InventoryLocationBalance::where('material_id', $draft->id)->count());

        // Step 2: Finalization with non-storage parent fails atomically and leaves Material as Draft
        try {
            $finSvc->finalize($draft, null, $this->admin);
            $this->fail('Expected failure when posting Initial Stock into non-storage location');
        } catch (ValidationException|\RuntimeException $e) {
            $this->assertEquals(Material::STATUS_DRAFT, $draft->fresh()->material_status);
            $this->assertEquals(0, StockLot::where('material_id', $draft->id)->count());
        }

        // Step 3: Fix location to eligible Bin B01 and finalize cleanly
        $finSvc->finalize($draft->fresh(), [
            'material_code' => $draft->material_code,
            'name' => $draft->name,
            'category_id' => $cat->id,
            'base_uom_id' => $uom->id,
            'qc_required' => true,
            'initial_stock_available' => true,
            'initial_stock_date' => now()->toDateString(),
            'initial_stock_rows' => [[
                'lot_number' => 'LOT-INIT-1',
                'quantity' => 250,
                'warehouse_id' => $whDetailed->id,
                'storage_location_id' => $binLoc1->id,
                'qc_status' => 'QC Pending',
            ]],
        ], $this->admin);

        $draft->refresh();
        $this->assertEquals(Material::STATUS_FINALIZED, $draft->material_status);
        $this->assertTrue((bool) $draft->initial_stock_posted);

        // Verify InventoryTransaction, InventoryLocationBalance, StockLot, StockLedger created with OPENING_STOCK
        $lot = StockLot::where('material_id', $draft->id)->firstOrFail();
        $this->assertEquals($binLoc1->id, $lot->storage_location_id);
        $this->assertEquals('QC Pending', $lot->qc_status);
        $this->assertEquals('OPENING_STOCK', $lot->source_type);

        $balance = InventoryLocationBalance::where('stock_lot_id', $lot->id)->firstOrFail();
        $this->assertEquals(250.0, (float) $balance->physical_quantity);
        $this->assertEquals(0.0, (float) $balance->available_quantity); // QC Pending excludes from eligible available qty

        $this->assertDatabaseHas('inventory_transactions', [
            'transaction_source_type' => 'OPENING_STOCK',
            'source_document_type' => 'MaterialInitialStock',
            'source_document_id' => $draft->initialStock->id,
        ]);

        // Duplicate Finalization attempt must NOT double-post Opening Stock
        try {
            $finSvc->finalize($draft, null, $this->admin);
            $this->fail('Expected ValidationException blocking duplicate finalization');
        } catch (ValidationException $e) {
            $this->assertEquals(1, StockLot::where('material_id', $draft->id)->count());
        }
    }

    public function test_same_warehouse_location_transfer_reservations_fifo_fefo_and_reversal(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-TRN-' . substr(uniqid(), -4),
            'name' => 'Transfer Mapping WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);
        $binType = LocationType::where('code', 'BIN')->firstOrFail();
        $binA = StorageLocation::create([
            'warehouse_id' => $wh->id, 'location_type_id' => $binType->id,
            'location_code' => 'B-A-' . uniqid(), 'name' => 'Bin A',
            'is_inventory_storage' => true, 'status' => 'Active',
        ]);
        $binB = StorageLocation::create([
            'warehouse_id' => $wh->id, 'location_type_id' => $binType->id,
            'location_code' => 'B-B-' . uniqid(), 'name' => 'Bin B',
            'is_inventory_storage' => true, 'status' => 'Active',
        ]);

        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code' => 'MAT-TRN-' . uniqid(),
            'name' => 'Transfer Material ' . uniqid(),
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $stockSvc = app(StockService::class);

        // Two lots with different expiries for FEFO test
        $lotLater = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-LATE-' . uniqid(),
            'warehouse_id' => $wh->id,
            'storage_location_id' => $binA->id,
            'quantity' => 500,
            'expiry_date' => now()->addDays(90)->toDateString(),
            'qc_status' => 'QC Approved',
        ]);
        $lotEarlier = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-EARLY-' . uniqid(),
            'warehouse_id' => $wh->id,
            'storage_location_id' => $binA->id,
            'quantity' => 200,
            'expiry_date' => now()->addDays(15)->toDateString(),
            'qc_status' => 'QC Approved',
        ]);

        $suggestions = $stockSvc->suggestLotsFifoFefo($mat->id, 'FEFO', $wh->id);
        $this->assertEquals($lotEarlier->id, $suggestions->first()->id);

        // Same-warehouse location transfer: 200 KG from Bin A -> Bin B
        $resTransfer = $this->actingAs($this->admin)->post(route('inventory.transfers.store'), [
            'stock_lot_id' => $lotLater->id,
            'to_warehouse_id' => $wh->id,
            'to_storage_location_id' => $binB->id,
            'quantity' => 200,
            'reason' => 'Move within WH to Bin B',
        ]);
        if (session('error')) {
            $this->fail('Transfer returned session error: ' . session('error'));
        }
        $resTransfer->assertSessionHasNoErrors()->assertRedirect(route('inventory.transfers.index'));

        $this->assertEquals(300.0, (float) $lotLater->fresh()->available_qty);
        $destLot = StockLot::where('lot_number', $lotLater->lot_number)->where('storage_location_id', $binB->id)->firstOrFail();
        $this->assertEquals(200.0, (float) $destLot->available_qty);

        // Optional reservation + partial consume + release
        $reservation = $stockSvc->createReservation([
            'stock_lot_id' => $lotLater->id,
            'quantity' => 100,
            'source_type' => 'Production',
            'source_document_no' => 'BATCH-RSV-01',
        ]);
        $balAfterRsv = InventoryLocationBalance::where('stock_lot_id', $lotLater->id)->firstOrFail();
        $this->assertEquals(300.0, (float) $balAfterRsv->physical_quantity);
        $this->assertEquals(100.0, (float) $balAfterRsv->reserved_quantity);
        $this->assertEquals(200.0, (float) $balAfterRsv->available_quantity);

        $stockSvc->consumeReservation($reservation->id, 60, 'BATCH-RSV-01');
        $this->assertEquals(40.0, $reservation->fresh()->remaining_reserved);

        $stockSvc->releaseReservation($reservation->id, 40, 'Unused excess returned to available');
        $balAfterRel = InventoryLocationBalance::where('stock_lot_id', $lotLater->id)->firstOrFail();
        $this->assertEquals(240.0, (float) $balAfterRel->physical_quantity);
        $this->assertEquals(0.0, (float) $balAfterRel->reserved_quantity);
        $this->assertEquals(240.0, (float) $balAfterRel->available_quantity);

        // Negative stock prevented on over-consume
        try {
            $stockSvc->consume($lotEarlier->id, 999, 'OVER-ISSUE', null, false);
            $this->fail('Expected negative stock prevention');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }

        // Direct consumption & reversal via STOCK_REVERSAL
        $consumedArr = $stockSvc->consumeWithLedger($lotEarlier->id, 50, 'BATCH-REV-1', null, false);
        $txToReverse = InventoryTransaction::where('transaction_source_type', 'PRODUCTION_CONSUMPTION')
            ->where('source_document_no', 'BATCH-REV-1')
            ->firstOrFail();
        $revTx = $stockSvc->reverseTransaction($txToReverse->id, 'Entered wrong qty', $this->admin->id);
        $this->assertEquals('STOCK_REVERSAL', $revTx->transaction_source_type);
        $this->assertEquals(200.0, (float) $lotEarlier->fresh()->available_qty);
    }

    public function test_opening_entry_route_redirects_and_ui_hides_standalone_opening_stock(): void
    {
        $resDash = $this->actingAs($this->admin)->get(route('inventory.dashboard'));
        $resDash->assertStatus(200)->assertDontSee('Opening Stock Entry');

        $resForm = $this->actingAs($this->admin)->get(route('inventory.stock.opening-entry-form'));
        $resForm->assertRedirect(route('masters.materials.index'));
    }
}
