<?php

namespace Tests\Feature;

use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\InventoryLocationBalance;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StockTransfer;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PermissionService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class GrnEditAndStockTransferTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::where('email', 'admin@gmail.com')->first() ?? User::firstOrFail();
    }

    public function test_grn_index_shows_edit_pencil_and_direct_grn_edit_syncs_stock_and_balances(): void
    {
        $supplier1 = Supplier::where('status', 'Active')->firstOrFail();
        $supplier2 = Supplier::where('status', 'Active')->where('id', '!=', $supplier1->id)->first() ?? $supplier1;
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $cat = MaterialCategory::where('purchase_applicable', true)->where('inventory_applicable', true)->first()
            ?? MaterialCategory::firstOrFail();

        $whA = Warehouse::create([
            'code' => 'WH-GA-' . substr(uniqid(), -4),
            'name' => 'GRN Source RM WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);
        $whB = Warehouse::create([
            'code' => 'WH-GB-' . substr(uniqid(), -4),
            'name' => 'GRN Detailed RM WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'storage_configuration_status' => 'Configured',
            'status' => 'Active',
        ]);
        $binType = LocationType::where('code', 'BIN')->firstOrFail();
        $binB1 = StorageLocation::create([
            'warehouse_id' => $whB->id,
            'location_type_id' => $binType->id,
            'location_code' => 'GB-B01-' . uniqid(),
            'name' => 'Bin B01',
            'is_inventory_storage' => true,
            'status' => 'Active',
        ]);

        $mat1 = Material::create([
            'material_code' => 'MAT-G1-' . uniqid(),
            'name' => 'Edit GRN Herb 1',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'purchase_applicable' => true,
            'inventory_applicable' => true,
            'qc_required' => false,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);
        $mat2 = Material::create([
            'material_code' => 'MAT-G2-' . uniqid(),
            'name' => 'Edit GRN Herb 2',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'purchase_applicable' => true,
            'inventory_applicable' => true,
            'qc_required' => false,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        // Create Direct GRN
        $storeRes = $this->actingAs($this->admin)->post(route('purchase.grn.store'), [
            'supplier_id' => $supplier1->id,
            'warehouse_id' => $whA->id,
            'invoice_number' => 'INV-ORIG-01',
            'vehicle_number' => 'MH-12-AA-1111',
            'gate_pass_number' => 'GP-101',
            'remarks' => 'Initial receipt note',
            'items' => [[
                'material_id' => $mat1->id,
                'received_quantity' => 50,
                'uom_id' => $uom->id,
                'vendor_lot_number' => 'VLOT-1',
            ]],
        ]);
        $storeRes->assertRedirect();

        $grn = Grn::where('invoice_number', 'INV-ORIG-01')->with('items')->firstOrFail();
        $grnItem = $grn->items->firstOrFail();
        $lot = StockLot::where('grn_item_id', $grnItem->id)->firstOrFail();
        $this->assertEquals(50.0, (float) $lot->available_qty);

        // Index shows pencil icon & parsed vehicle number
        $indexRes = $this->actingAs($this->admin)->get(route('purchase.grn.index'));
        $indexRes->assertStatus(200)
            ->assertSee(route('purchase.grn.edit', $grn), false)
            ->assertSee('bi-pencil', false)
            ->assertSee('MH-12-AA-1111');

        // Edit page loads cleanly
        $editRes = $this->actingAs($this->admin)->get(route('purchase.grn.edit', $grn));
        $editRes->assertStatus(200)
            ->assertSee('INV-ORIG-01')
            ->assertSee('MH-12-AA-1111')
            ->assertSee('GP-101');

        // Update Direct GRN via AJAX PUT: move to Detailed WH B + Bin B01, change qty 50 -> 80, add mat2 (20)
        $updateRes = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'supplier_id' => $supplier2->id,
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $whB->id,
            'invoice_number' => 'INV-EDIT-02',
            'vehicle_number' => 'MH-14-BB-2222',
            'gate_pass_number' => 'GP-202',
            'remarks' => 'Updated receipt note',
            'items' => [
                [
                    'id' => $grnItem->id,
                    'material_id' => $mat1->id,
                    'vendor_lot_number' => 'VLOT-1-UPD',
                    'received_quantity' => 80,
                    'uom_id' => $uom->id,
                    'storage_location_id' => $binB1->id,
                    'unit_cost' => 150,
                ],
                [
                    'material_id' => $mat2->id,
                    'vendor_lot_number' => 'VLOT-2-NEW',
                    'received_quantity' => 20,
                    'uom_id' => $uom->id,
                    'storage_location_id' => $binB1->id,
                    'unit_cost' => 75,
                ],
            ],
        ]);
        $updateRes->assertStatus(200)->assertJson(['success' => true]);

        $grn->refresh();
        $grn->load('items');
        $this->assertEquals($supplier2->id, $grn->supplier_id);
        $this->assertEquals($whB->id, $grn->warehouse_id);
        $this->assertEquals('INV-EDIT-02', $grn->invoice_number);
        $this->assertEquals('MH-14-BB-2222', $grn->vehicle_number);
        $this->assertEquals('GP-202', $grn->gate_pass_number);
        $this->assertEquals('Updated receipt note', $grn->clean_remarks);
        $this->assertCount(2, $grn->items);

        $lot->refresh();
        $this->assertEquals($whB->id, $lot->warehouse_id);
        $this->assertEquals($binB1->id, $lot->storage_location_id);
        $this->assertEquals(80.0, (float) $lot->received_qty);
        $this->assertEquals(80.0, (float) $lot->available_qty);
        $this->assertEquals(150.0, (float) $lot->unit_cost);

        // Old WH A location balance should be cleared; WH B Bin B01 should have 80 + 20
        $this->assertEquals(0, InventoryLocationBalance::where('stock_lot_id', $lot->id)->where('warehouse_id', $whA->id)->count());
        $bal1 = InventoryLocationBalance::where('stock_lot_id', $lot->id)->where('warehouse_id', $whB->id)->where('storage_location_id', $binB1->id)->firstOrFail();
        $this->assertEquals(80.0, (float) $bal1->available_quantity);

        $newItem = $grn->items->where('material_id', $mat2->id)->firstOrFail();
        $newLot = StockLot::where('grn_item_id', $newItem->id)->firstOrFail();
        $this->assertEquals(20.0, (float) $newLot->available_qty);
        $this->assertEquals($binB1->id, $newLot->storage_location_id);

        // Verify immutable StockLedger entries recorded for edits
        $this->assertTrue(StockLedger::where('reference_type', 'GRN')->where('reference_id', $grn->id)->where('transaction_type', 'GRN Revision Inward')->exists());
    }

    public function test_po_linked_grn_edit_syncs_po_received_qty_and_status_and_blocks_over_receipt(): void
    {
        $supplier = Supplier::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $cat = MaterialCategory::where('purchase_applicable', true)->where('inventory_applicable', true)->first()
            ?? MaterialCategory::firstOrFail();
        $wh = Warehouse::where('status', 'Active')->where('detailed_location_tracking', false)->firstOrFail();

        $mat = Material::create([
            'material_code' => 'MAT-POG-' . uniqid(),
            'name' => 'PO GRN Material',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'purchase_applicable' => true,
            'inventory_applicable' => true,
            'qc_required' => false,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-TEST-' . uniqid(),
            'supplier_id' => $supplier->id,
            'po_date' => now()->toDateString(),
            'status' => 'Approved',
            'subtotal' => 1000,
            'taxable_amount' => 1000,
            'total_amount' => 1000,
        ]);
        $poItem = PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'material_id' => $mat->id,
            'quantity' => 100,
            'received_qty' => 0,
            'uom_id' => $uom->id,
            'rate' => 10,
            'taxable_amount' => 1000,
            'gst_rate' => 0,
            'gst_amount' => 0,
            'total_amount' => 1000,
        ]);

        // Receive 40 out of 100 -> Partially Received
        $this->actingAs($this->admin)->post(route('purchase.grn.store-from-po'), [
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $wh->id,
            'invoice_number' => 'PINV-PO-1',
            'items' => [[
                'po_item_id' => $poItem->id,
                'material_id' => $mat->id,
                'uom_id' => $uom->id,
                'received_quantity' => 40,
            ]],
        ])->assertRedirect();

        $po->refresh();
        $poItem->refresh();
        $this->assertEquals('Partially Received', $po->status);
        $this->assertEquals(40.0, (float) $poItem->received_qty);

        $grn = Grn::where('purchase_order_id', $po->id)->with('items')->firstOrFail();
        $grnItem = $grn->items->firstOrFail();

        // Over-receipt (120 > 100) must fail with 422
        $overRes = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $wh->id,
            'invoice_number' => 'PINV-PO-1',
            'items' => [[
                'id' => $grnItem->id,
                'purchase_order_item_id' => $poItem->id,
                'material_id' => $mat->id,
                'uom_id' => $uom->id,
                'received_quantity' => 120,
            ]],
        ]);
        $overRes->assertStatus(422);

        // Update to full 100 -> PO becomes Fully Received
        $fullRes = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $wh->id,
            'invoice_number' => 'PINV-PO-1-UPD',
            'items' => [[
                'id' => $grnItem->id,
                'purchase_order_item_id' => $poItem->id,
                'material_id' => $mat->id,
                'uom_id' => $uom->id,
                'received_quantity' => 100,
            ]],
        ]);
        $fullRes->assertStatus(200)->assertJson(['success' => true]);

        $this->assertEquals('Fully Received', $po->fresh()->status);
        $this->assertEquals(100.0, (float) $poItem->fresh()->received_qty);
        $this->assertEquals(100.0, (float) StockLot::where('grn_item_id', $grnItem->id)->firstOrFail()->available_qty);
    }

    public function test_stock_transfer_has_source_warehouse_before_destination_and_validates_lot_warehouse(): void
    {
        $whA = Warehouse::create([
            'code' => 'WH-S1-' . substr(uniqid(), -4),
            'name' => 'Alpha Source WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);
        $whB = Warehouse::create([
            'code' => 'WH-D1-' . substr(uniqid(), -4),
            'name' => 'Beta Dest WH',
            'type' => 'Chemical',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);

        $uom = Uom::where('status', 'Active')->firstOrFail();
        $cat = MaterialCategory::where('inventory_applicable', true)->first() ?? MaterialCategory::firstOrFail();
        $mat = Material::create([
            'material_code' => 'MAT-ST-' . uniqid(),
            'name' => 'Transfer Herb',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'inventory_applicable' => true,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $stockSvc = app(StockService::class);
        $lotA = $stockSvc->inward([
            'material_id' => $mat->id,
            'lot_number' => 'LOT-SRC-' . uniqid(),
            'warehouse_id' => $whA->id,
            'quantity' => 100,
            'qc_status' => 'QC Approved',
        ]);

        // Transfer form shows Source Warehouse before Destination Warehouse
        $createRes = $this->actingAs($this->admin)->get(route('inventory.transfers.create'));
        $createRes->assertStatus(200);
        $html = $createRes->getContent();
        $fromPos = strpos($html, 'id="transferFromWh"');
        $toPos = strpos($html, 'id="transferToWh"');
        $this->assertNotFalse($fromPos);
        $this->assertNotFalse($toPos);
        $this->assertTrue($fromPos < $toPos, 'From Warehouse dropdown must appear before Destination Warehouse dropdown.');
        $createRes->assertSee($whA->name, false);
        $createRes->assertSee($whB->name, false);

        // Mismatched source warehouse is rejected
        $badRes = $this->actingAs($this->admin)->postJson(route('inventory.transfers.store'), [
            'from_warehouse_id' => $whB->id,
            'to_warehouse_id' => $whA->id,
            'reason' => 'Wrong source warehouse test',
            'items' => [[
                'stock_lot_id' => $lotA->id,
                'quantity' => 25,
            ]],
        ]);
        $badRes->assertStatus(422)->assertJsonValidationErrors(['items.0.stock_lot_id']);

        // Valid transfer updates source & destination warehouse stock and balances
        $okRes = $this->actingAs($this->admin)->postJson(route('inventory.transfers.store'), [
            'from_warehouse_id' => $whA->id,
            'to_warehouse_id' => $whB->id,
            'reason' => 'Valid transfer from Alpha to Beta',
            'items' => [[
                'stock_lot_id' => $lotA->id,
                'quantity' => 25,
            ]],
        ]);
        $okRes->assertStatus(200)->assertJson(['success' => true]);

        $this->assertEquals(75.0, (float) $lotA->fresh()->available_qty);
        $destLot = StockLot::where('warehouse_id', $whB->id)->where('lot_number', $lotA->lot_number)->firstOrFail();
        $this->assertEquals(25.0, (float) $destLot->available_qty);

        $this->assertEquals(75.0, (float) InventoryLocationBalance::where('stock_lot_id', $lotA->id)->firstOrFail()->available_quantity);
        $this->assertEquals(25.0, (float) InventoryLocationBalance::where('stock_lot_id', $destLot->id)->firstOrFail()->available_quantity);
        $this->assertDatabaseHas('stock_transfers', [
            'from_warehouse_id' => $whA->id,
            'to_warehouse_id' => $whB->id,
            'stock_lot_id' => $lotA->id,
            'quantity' => 25,
        ]);
    }

    public function test_in_use_grn_blocks_unsafe_changes_while_allowing_safe_updates_and_modal_requests(): void
    {
        $supplier = Supplier::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $cat = MaterialCategory::where('purchase_applicable', true)->where('inventory_applicable', true)->first()
            ?? MaterialCategory::firstOrFail();

        $wh1 = Warehouse::create([
            'code' => 'WH-U1-' . substr(uniqid(), -4),
            'name' => 'InUse WH 1',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);
        $wh2 = Warehouse::create([
            'code' => 'WH-U2-' . substr(uniqid(), -4),
            'name' => 'InUse WH 2',
            'type' => 'Raw Material',
            'detailed_location_tracking' => false,
            'status' => 'Active',
        ]);

        $mat = Material::create([
            'material_code' => 'MAT-USE-' . uniqid(),
            'name' => 'InUse Herb',
            'category_id' => $cat->id,
            'material_category' => 'Raw',
            'base_uom_id' => $uom->id,
            'purchase_applicable' => true,
            'inventory_applicable' => true,
            'qc_required' => false,
            'material_status' => Material::STATUS_FINALIZED,
            'status' => 'Active',
        ]);

        $this->actingAs($this->admin)->post(route('purchase.grn.store'), [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $wh1->id,
            'invoice_number' => 'INV-USE-1',
            'items' => [[
                'material_id' => $mat->id,
                'received_quantity' => 100,
                'uom_id' => $uom->id,
            ]],
        ])->assertRedirect();

        $grn = Grn::where('invoice_number', 'INV-USE-1')->with('items')->firstOrFail();
        $item = $grn->items->firstOrFail();
        $lot = StockLot::where('grn_item_id', $item->id)->firstOrFail();

        // Consume 60 from the lot (40 left available)
        app(StockService::class)->consume($lot->id, 60, 'BATCH-USE-01', null, false);

        // Modal header rendering check for both GRN edit and Transfer create
        $this->actingAs($this->admin)->withHeader('X-Sattva-Modal', '1')
            ->get(route('purchase.grn.edit', $grn))
            ->assertStatus(200)
            ->assertSee('In Use');
        $this->actingAs($this->admin)->withHeader('X-Sattva-Modal', '1')
            ->get(route('inventory.transfers.create'))
            ->assertStatus(200)
            ->assertSee('From Warehouse');

        // Changing warehouse on an in-use lot must be blocked with 422
        $whErr = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $wh2->id,
            'invoice_number' => 'INV-USE-1',
            'items' => [[
                'id' => $item->id,
                'material_id' => $mat->id,
                'received_quantity' => 100,
                'uom_id' => $uom->id,
            ]],
        ]);
        $whErr->assertStatus(422);

        // Reducing qty below consumed (100 -> 50, reduction 50 > 40 avail) must be blocked with 422
        $qtyErr = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $wh1->id,
            'invoice_number' => 'INV-USE-1',
            'items' => [[
                'id' => $item->id,
                'material_id' => $mat->id,
                'received_quantity' => 50,
                'uom_id' => $uom->id,
            ]],
        ]);
        $qtyErr->assertStatus(422);

        // Safe update (invoice updated & qty increased 100 -> 120) succeeds and adds +20 to available_qty (40 -> 60)
        $safeOk = $this->actingAs($this->admin)->putJson(route('purchase.grn.update', $grn), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'warehouse_id' => $wh1->id,
            'invoice_number' => 'INV-USE-UPDATED',
            'vehicle_number' => 'MH-01-XY-9999',
            'items' => [[
                'id' => $item->id,
                'material_id' => $mat->id,
                'received_quantity' => 120,
                'uom_id' => $uom->id,
            ]],
        ]);
        $safeOk->assertStatus(200)->assertJson(['success' => true]);

        $this->assertEquals('INV-USE-UPDATED', $grn->fresh()->invoice_number);
        $this->assertEquals(120.0, (float) $lot->fresh()->received_qty);
        $this->assertEquals(60.0, (float) $lot->fresh()->available_qty);
    }
}
