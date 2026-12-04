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

    public function test_stock_transfer_scalability_endpoints_date_status_and_qc_expiry_validation(): void
    {
        $whSrc = Warehouse::create([
            'code' => 'WH-TS-' . substr(uniqid(), -4),
            'name' => 'Transfer Src WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);
        $whDst = Warehouse::create([
            'code' => 'WH-TD-' . substr(uniqid(), -4),
            'name' => 'Transfer Dest WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);

        $binType = LocationType::where('code', 'BIN')->firstOrFail();
        $rackType = LocationType::where('code', 'RACK')->firstOrFail();

        $srcBin = StorageLocation::create([
            'warehouse_id' => $whSrc->id, 'location_type_id' => $binType->id,
            'location_code' => 'TS-B01-' . uniqid(), 'name' => 'Source Bin',
            'is_inventory_storage' => true, 'status' => 'Active',
        ]);
        $dstRack = StorageLocation::create([
            'warehouse_id' => $whDst->id, 'location_type_id' => $rackType->id,
            'location_code' => 'TD-R01-' . uniqid(), 'name' => 'Non-Storage Rack',
            'is_inventory_storage' => false, 'status' => 'Active',
        ]);
        $dstBin = StorageLocation::create([
            'warehouse_id' => $whDst->id, 'location_type_id' => $binType->id,
            'location_code' => 'TD-B02-' . uniqid(), 'name' => 'Target Storage Bin',
            'is_inventory_storage' => true, 'status' => 'Active',
        ]);
        $dstInactive = StorageLocation::create([
            'warehouse_id' => $whDst->id, 'location_type_id' => $binType->id,
            'location_code' => 'TD-B99-' . uniqid(), 'name' => 'Inactive Bin',
            'is_inventory_storage' => true, 'status' => 'Inactive',
        ]);

        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code' => 'MAT-XFER-' . uniqid(),
            'name' => 'Transfer Spec Herb ' . uniqid(),
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'inventory_applicable' => true,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $stockSvc = app(StockService::class);
        $validLot = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-OK-' . uniqid(),
            'warehouse_id' => $whSrc->id,
            'storage_location_id' => $srcBin->id,
            'quantity' => 150,
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'qc_status' => 'QC Approved',
        ]);
        $holdLot = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-HOLD-' . uniqid(),
            'warehouse_id' => $whSrc->id,
            'storage_location_id' => $srcBin->id,
            'quantity' => 50,
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'qc_status' => 'QC Hold',
        ]);
        $expiredLot = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-EXP-' . uniqid(),
            'warehouse_id' => $whSrc->id,
            'storage_location_id' => $srcBin->id,
            'quantity' => 40,
            'expiry_date' => now()->subDays(5)->toDateString(),
            'qc_status' => 'QC Approved',
        ]);

        // Create modal view shows preview Transfer ID, datetime-local Transfer Date, Status Posted, and does NOT preload all locations
        $createRes = $this->actingAs($this->admin)->withHeader('X-Sattva-Modal', '1')->get(route('inventory.transfers.create'));
        $createRes->assertStatus(200)
            ->assertSee('Transfer ID', false)
            ->assertSee('name="transfer_date"', false)
            ->assertSee('Posted', false)
            ->assertSee('Source Location', false)
            ->assertSee('UOM', false)
            ->assertDontSee($dstBin->location_code, false)
            ->assertDontSee($dstRack->location_code, false);

        // Destination locations AJAX endpoint returns ONLY active inventory_storage=true locations in to_warehouse_id
        $locRes = $this->actingAs($this->admin)->getJson(route('inventory.transfers.locations', [
            'warehouse_id' => $whDst->id,
            'q' => 'TD-B',
        ]));
        $locRes->assertStatus(200)
            ->assertJson(['detailed_location_tracking' => true])
            ->assertJsonFragment(['id' => $dstBin->id, 'location_code' => $dstBin->location_code])
            ->assertJsonMissing(['id' => $dstRack->id])
            ->assertJsonMissing(['id' => $dstInactive->id]);

        // Lots AJAX endpoint returns only QC-approved, non-expired lots
        $lotRes = $this->actingAs($this->admin)->getJson(route('inventory.transfers.lots', [
            'warehouse_id' => $whSrc->id,
            'material_id' => $mat->id,
        ]));
        $lotRes->assertStatus(200)
            ->assertJsonFragment(['id' => $validLot->id, 'lot_number' => $validLot->lot_number])
            ->assertJsonMissing(['id' => $holdLot->id])
            ->assertJsonMissing(['id' => $expiredLot->id]);

        // QC Hold and Expired lots are blocked by StockTransferController::store and StockService::transfer
        $this->actingAs($this->admin)->postJson(route('inventory.transfers.store'), [
            'from_warehouse_id' => $whSrc->id,
            'to_warehouse_id' => $whDst->id,
            'transfer_date' => '2026-12-04T14:30',
            'items' => [[
                'stock_lot_id' => $holdLot->id,
                'quantity' => 10,
                'to_location_id' => $dstBin->id,
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['items.0.stock_lot_id']);

        try {
            $stockSvc->transfer($expiredLot->id, $whDst->id, $dstBin->id, 10, 'Expired test', $this->admin->id);
            $this->fail('Expected RuntimeException for expired lot transfer');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Expired lot', $e->getMessage());
        }

        // Valid transfer persists submitted transfer_date and status='Posted'
        $okRes = $this->actingAs($this->admin)->postJson(route('inventory.transfers.store'), [
            'from_warehouse_id' => $whSrc->id,
            'to_warehouse_id' => $whDst->id,
            'transfer_date' => '2026-12-04T15:45',
            'reason' => 'Scheduled spec transfer',
            'items' => [[
                'stock_lot_id' => $validLot->id,
                'quantity' => 30,
                'to_location_id' => $dstBin->id,
            ]],
        ]);
        $okRes->assertStatus(200)->assertJson(['success' => true]);

        $transfer = \App\Models\StockTransfer::where('stock_lot_id', $validLot->id)->latest('id')->firstOrFail();
        $this->assertEquals('Posted', $transfer->status);
        $this->assertEquals('2026-12-04 15:45:00', $transfer->transfer_date->format('Y-m-d H:i:s'));
    }

    public function test_location_mapping_modals_filters_partial_release_and_manual_reversal_reason(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-LM-' . substr(uniqid(), -4),
            'name' => 'LocMap Spec WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);
        $binType = LocationType::where('code', 'BIN')->firstOrFail();
        $bin = StorageLocation::create([
            'warehouse_id' => $wh->id, 'location_type_id' => $binType->id,
            'location_code' => 'LM-B01-' . uniqid(), 'name' => 'LM Bin 1',
            'is_inventory_storage' => true, 'status' => 'Active',
        ]);
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code' => 'MAT-LM-' . uniqid(),
            'name' => 'LocMap Herb ' . uniqid(),
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'inventory_applicable' => true,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $stockSvc = app(StockService::class);
        $lot = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-LM-' . uniqid(),
            'warehouse_id' => $wh->id,
            'storage_location_id' => $bin->id,
            'quantity' => 100,
            'qc_status' => 'QC Approved',
        ]);

        // Index renders all Section 8.3 columns, filters, and modals
        $idxRes = $this->actingAs($this->admin)->get(route('inventory.location-mapping.index', [
            'warehouse_id' => $wh->id,
            'status' => 'Active',
            'availability' => 'available',
            'transaction_source' => 'STOCK_INWARD',
            'date_from' => now()->toDateString(),
            'date_to' => now()->toDateString(),
        ]));
        $idxRes->assertStatus(200)
            ->assertSee('Mapping ID', false)
            ->assertSee('Material Code', false)
            ->assertSee('Lot Status / Expiry', false)
            ->assertSee('Last Transaction Ref', false)
            ->assertSee('Updated At', false)
            ->assertSee('Source Document', false)
            ->assertSee('Posted By', false)
            ->assertSee('Posted At', false)
            ->assertSee('id="reserveStockModal"', false)
            ->assertSee('id="releaseReservationModal"', false)
            ->assertSee('id="reverseTransactionModal"', false)
            ->assertSee('id="fifoSuggestionsModal"', false)
            ->assertDontSee('Authorized manual reversal', false);

        // Dynamic locations filter endpoint
        $this->actingAs($this->admin)->getJson(route('inventory.location-mapping.locations', ['warehouse_id' => $wh->id]))
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $bin->id, 'location_code' => $bin->location_code]);

        // Eligible lots endpoint
        $this->actingAs($this->admin)->getJson(route('inventory.location-mapping.eligible-lots', ['warehouse_id' => $wh->id, 'material_id' => $mat->id]))
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $lot->id, 'lot_number' => $lot->lot_number]);

        // Reserve Stock via modal endpoint (over-reserve blocked, valid reserve succeeds)
        $this->actingAs($this->admin)->postJson(route('inventory.location-mapping.reserve'), [
            'source_type' => 'Production',
            'source_document_no' => 'BATCH-SPEC-01',
            'stock_lot_id' => $lot->id,
            'quantity' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors(['quantity']);

        $this->actingAs($this->admin)->postJson(route('inventory.location-mapping.reserve'), [
            'source_type' => 'Production',
            'source_document_no' => 'BATCH-SPEC-01',
            'stock_lot_id' => $lot->id,
            'quantity' => 40,
        ])->assertStatus(200)->assertJson(['success' => true]);

        $reservation = InventoryReservation::where('stock_lot_id', $lot->id)->firstOrFail();
        $bal = InventoryLocationBalance::where('stock_lot_id', $lot->id)->firstOrFail();
        $this->assertEquals(40.0, (float) $bal->reserved_quantity);
        $this->assertEquals(60.0, (float) $bal->available_quantity);

        // Release requires mandatory reason & <= remaining; partial release of 15 works accurately
        $this->actingAs($this->admin)->postJson(route('inventory.location-mapping.release-reservation', $reservation), [
            'quantity' => 15,
            'reason' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $this->actingAs($this->admin)->postJson(route('inventory.location-mapping.release-reservation', $reservation), [
            'quantity' => 15,
            'reason' => 'Batch qty reduced',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $reservation->refresh();
        $bal->refresh();
        $this->assertEquals(15.0, (float) $reservation->released_quantity);
        $this->assertEquals(25.0, $reservation->remaining_reserved);
        $this->assertEquals(25.0, (float) $bal->reserved_quantity);
        $this->assertEquals(75.0, (float) $bal->available_quantity);

        // Reverse transaction enforces non-empty user reason
        $tx = InventoryTransaction::where('transaction_source_type', 'STOCK_INWARD')
            ->where('warehouse_id', $wh->id)
            ->latest('id')
            ->firstOrFail();

        $this->actingAs($this->admin)->postJson(route('inventory.location-mapping.reverse-transaction', $tx), [
            'reason' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);
    }
}
