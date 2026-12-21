<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\LocationType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProductMasterSevenCardSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_create_view_renders_seven_cards_all_new_fields_and_save_and_new_button(): void
    {
        $res = $this->get(route('masters.products.create'));
        $res->assertStatus(200)
            ->assertSee('1. Basic Product Information')
            ->assertSee('2. Unit &amp; Product Identification', false)
            ->assertSee('3. Opening Stock &amp; Lot Details', false)
            ->assertSee('4. Sales &amp; Tax Information', false)
            ->assertSee('5. Storage &amp; Location Mapping', false)
            ->assertSee('6. Quality &amp; Shelf-Life Settings', false)
            ->assertSee('7. More Options')
            ->assertSee('name="moq"', false)
            ->assertSee('name="gst_applicable"', false)
            ->assertSee('name="cess_applicable"', false)
            ->assertSee('name="cess_rate"', false)
            ->assertSee('name="default_warehouse_id"', false)
            ->assertSee('name="default_storage_location_id"', false)
            ->assertSee('name="shelf_life_applicable"', false)
            ->assertSee('name="shelf_life_unit"', false)
            ->assertSee('name="remarks"', false)
            ->assertSee('name="opening_stock_available"', false)
            ->assertSee('data-save-and-new-btn="1"', false)
            ->assertSee('data-keep-select="1"', false)
            ->assertSee('data-keep-status-select="1"', false)
            ->assertSee('(keep blank, it autogenerates)')
            ->assertDontSee('Material Type')
            ->assertDontSee('name="product_type"', false)
            ->assertDontSee('Minimum Order Alert Quantity')
            ->assertDontSee('name="min_stock"', false)
            ->assertDontSee('Purchase Price')
            ->assertDontSee('name="purchase_price"', false);

        // Verify X-Sattva-Modal AJAX fragment also renders the 7-card form and Save & New button cleanly
        $modalRes = $this->withHeaders(['X-Sattva-Modal' => '1'])->get(route('masters.products.create'));
        $modalRes->assertStatus(200)
            ->assertSee('id="productMasterFormRoot"', false)
            ->assertSee('data-save-and-new-btn="1"', false)
            ->assertSee('1. Basic Product Information');
    }

    public function test_create_product_with_new_fields_and_multi_row_opening_stock_lots(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('uom_code', 'KG')->first()
            ?? Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $altUom = Uom::where('status', 'Active')->where('id', '!=', $uom->id)->first();

        $detailedWh = Warehouse::create([
            'code'                       => 'WH-DET-' . substr(uniqid(), -4),
            'name'                       => 'Detailed FG Warehouse',
            'type'                       => 'Finished Goods',
            'detailed_location_tracking' => true,
            'status'                     => 'Active',
        ]);
        $rackType = LocationType::where('code', 'RACK')->firstOrFail();
        $invLoc = StorageLocation::create([
            'warehouse_id'         => $detailedWh->id,
            'location_type_id'     => $rackType->id,
            'location_code'        => 'FG-RACK-' . substr(uniqid(), -4),
            'name'                 => 'FG Rack 01',
            'rack_no'              => 'R01',
            'is_inventory_storage' => true,
            'status'               => 'Active',
        ]);

        $simpleWh = Warehouse::create([
            'code'                       => 'WH-SMP-' . substr(uniqid(), -4),
            'name'                       => 'Simple FG Warehouse',
            'type'                       => 'General',
            'detailed_location_tracking' => false,
            'status'                     => 'Active',
        ]);

        $explicitLotNo = 'LOT-7C-' . uniqid();
        $res = $this->postJson(route('masters.products.store'), [
            'name'                        => 'Standardized Ashwagandha 7Card',
            'product_type'                => 'Finished Goods',
            'product_category_id'         => $category->id,
            'status'                      => 'Active',
            'description'                 => 'Standardized root extract',
            'base_uom_id'                 => $uom->id,
            'hsn_code'                    => '13021990',
            'product_code'                => '',
            'part_number'                 => 'P-1001',
            'moq'                         => '25.5',
            'min_stock'                   => '10',
            'is_saleable'                 => '1',
            'purchase_price'              => '1200.00',
            'selling_price'               => '2850.00',
            'gst_applicable'              => '1',
            'gst_rate'                    => '18',
            'cess_applicable'             => '1',
            'cess_rate'                   => '2.50',
            'default_warehouse_id'        => $detailedWh->id,
            'default_storage_location_id' => $invLoc->id,
            'rack_number'                 => $invLoc->location_code,
            'storage_instructions'        => 'Store in cool dry place.',
            'batch_tracking'              => '1',
            'qc_required'                 => '1',
            'manufacturing_date_required' => '1',
            'expiry_date_required'        => '1',
            'shelf_life_applicable'       => '1',
            'shelf_life'                  => '2',
            'shelf_life_unit'             => 'Years',
            'alternate_uom_id'            => $altUom?->id,
            'conversion_factor'           => $altUom ? '1000' : null,
            'remarks'                     => 'Export grade extract',
            'opening_stock_available'     => '1',
            'opening_stock_rows'          => [
                [
                    'lot_number'          => $explicitLotNo,
                    'quantity'            => '100.5',
                    'mfg_date'            => '2026-10-01',
                    'expiry_date'         => '2028-10-01',
                    'qc_status'           => 'QC Approved',
                    'warehouse_id'        => $detailedWh->id,
                    'storage_location_id' => $invLoc->id,
                ],
                [
                    'lot_number'          => '',
                    'quantity'            => '50',
                    'mfg_date'            => '2026-10-05',
                    'expiry_date'         => '2028-10-05',
                    'qc_status'           => 'QC Pending',
                    'warehouse_id'        => $simpleWh->id,
                    'storage_location_id' => '',
                ],
            ],
        ]);

        $res->assertStatus(200)->assertJson([
            'success'  => true,
            'redirect' => route('masters.products.index'),
        ]);

        $product = Product::where('name', 'Standardized Ashwagandha 7Card')->firstOrFail();
        $this->assertNotEmpty($product->product_code);
        $this->assertEquals(25.5, (float) $product->moq);
        $this->assertTrue($product->gst_applicable);
        $this->assertEquals('18.00', $product->gst_rate);
        $this->assertTrue($product->cess_applicable);
        $this->assertEquals('2.50', $product->cess_rate);
        $this->assertEquals($detailedWh->id, $product->default_warehouse_id);
        $this->assertEquals($invLoc->id, $product->default_storage_location_id);
        $this->assertTrue($product->shelf_life_applicable);
        $this->assertEquals(2, $product->shelf_life);
        $this->assertEquals('Years', $product->shelf_life_unit);
        $this->assertEquals('Export grade extract', $product->remarks);
        $this->assertEquals(730, $product->shelfLifeDays());
        $this->assertSame('2028-10-01', $product->calculateExpiryDate('2026-10-01')?->toDateString());

        $lots = StockLot::where('product_id', $product->id)->orderBy('id')->get();
        $this->assertCount(2, $lots);

        // Lot 1: explicit lot, QC Approved, detailed location tracked, unit_cost = purchase_price
        $this->assertSame($explicitLotNo, $lots[0]->lot_number);
        $this->assertEquals($detailedWh->id, $lots[0]->warehouse_id);
        $this->assertEquals($invLoc->id, $lots[0]->storage_location_id);
        $this->assertEquals(100.5, (float) $lots[0]->received_qty);
        $this->assertEquals(100.5, (float) $lots[0]->available_qty);
        $this->assertEquals('1200.00', $lots[0]->unit_cost);
        $this->assertEquals('QC Approved', $lots[0]->qc_status);
        $this->assertEquals('OPENING_STOCK', $lots[0]->source_type);

        // Lot 2: auto-generated lot, QC Pending => available_qty = 0, received_qty = 50, warehouse-level
        $this->assertNotEmpty($lots[1]->lot_number);
        $this->assertEquals($simpleWh->id, $lots[1]->warehouse_id);
        $this->assertNull($lots[1]->storage_location_id);
        $this->assertEquals(50.0, (float) $lots[1]->received_qty);
        $this->assertEquals(0.0, (float) $lots[1]->available_qty);
        $this->assertEquals('QC Pending', $lots[1]->qc_status);

        $this->assertEquals(2, StockLedger::where('product_id', $product->id)->where('transaction_type', 'Opening Stock')->count());
        $this->assertNotNull(AuditTrail::where('record_reference', $lots[0]->lot_number)->where('action', 'opening_stock_entry')->first());
        $this->assertNotNull(AuditTrail::where('record_reference', $lots[1]->lot_number)->where('action', 'opening_stock_entry')->first());

        // Show page displays all new fields & lots cleanly
        $this->get(route('masters.products.show', $product))
            ->assertStatus(200)
            ->assertSee($explicitLotNo)
            ->assertSee('Export grade extract')
            ->assertSee('2 Years')
            ->assertSee('2.50%')
            ->assertSee('Detailed FG Warehouse');
    }

    public function test_save_and_new_redirects_to_create_for_both_http_and_ajax(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();

        $ajaxRes = $this->postJson(route('masters.products.store'), [
            'save_action'         => 'save_and_new',
            'name'                => 'Save & New AJAX Product ' . uniqid(),
            'product_type'        => 'Finished Goods',
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'purchase_price'      => 100,
            'selling_price'       => 200,
            'gst_applicable'      => '1',
            'gst_rate'            => '5',
            'rack_number'         => 'R-01',
            'min_stock'           => 5,
            'status'              => 'Active',
        ]);
        $ajaxRes->assertStatus(200)->assertJson([
            'success'  => true,
            'redirect' => route('masters.products.create'),
        ]);

        $httpRes = $this->post(route('masters.products.store'), [
            'save_action'         => 'save_and_new',
            'name'                => 'Save & New HTTP Product ' . uniqid(),
            'product_type'        => 'Finished Goods',
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'purchase_price'      => 100,
            'selling_price'       => 200,
            'gst_applicable'      => '0',
            'rack_number'         => 'R-02',
            'min_stock'           => 5,
            'status'              => 'Active',
        ]);
        $httpRes->assertRedirect(route('masters.products.create'));
    }

    public function test_gst_cess_shelf_life_and_opening_stock_conditional_validations(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom0 = Uom::create([
            'uom_code'          => 'PCS' . substr(uniqid(), -3),
            'uom_name'          => 'Pieces Zero Prec',
            'uom_type'          => 'Quantity / Count',
            'category'          => 'Count',
            'is_stock_unit'     => true,
            'decimal_precision' => 0,
            'status'            => 'Active',
        ]);

        $detailedWh = Warehouse::create([
            'code'                       => 'WH-VAL-' . substr(uniqid(), -4),
            'name'                       => 'Validation Detailed WH',
            'type'                       => 'Finished Goods',
            'detailed_location_tracking' => true,
            'status'                     => 'Active',
        ]);
        $rackType = LocationType::where('code', 'RACK')->firstOrFail();
        $nonInvLoc = StorageLocation::create([
            'warehouse_id'         => $detailedWh->id,
            'location_type_id'     => $rackType->id,
            'location_code'        => 'NON-INV-' . substr(uniqid(), -4),
            'name'                 => 'Staging Non Inv',
            'rack_no'              => 'S01',
            'is_inventory_storage' => false,
            'status'               => 'Active',
        ]);

        // 1. Missing cess_rate when cess_applicable=1, missing shelf_life when shelf_life_applicable=1,
        //    and empty opening_stock_rows when opening_stock_available=1
        $res1 = $this->postJson(route('masters.products.store'), [
            'name'                    => 'Invalid Conditional Product',
            'product_type'            => 'Finished Goods',
            'product_category_id'     => $category->id,
            'base_uom_id'             => $uom0->id,
            'purchase_price'          => 10,
            'selling_price'           => 20,
            'gst_applicable'          => '1',
            'gst_rate'                => '18',
            'cess_applicable'         => '1',
            'cess_rate'               => '',
            'shelf_life_applicable'   => '1',
            'shelf_life'              => '',
            'shelf_life_unit'         => 'InvalidUnit',
            'opening_stock_available' => '1',
            'opening_stock_rows'      => [],
            'rack_number'             => 'R-01',
            'min_stock'               => 1,
            'status'                  => 'Active',
        ]);
        $res1->assertStatus(422)->assertJsonValidationErrors([
            'cess_rate',
            'shelf_life',
            'shelf_life_unit',
            'opening_stock_rows',
        ]);

        // 2. Row-level checks: UOM decimal precision, duplicate lot, expiry < mfg, non-inventory location
        $res2 = $this->postJson(route('masters.products.store'), [
            'name'                    => 'Invalid Rows Product',
            'product_type'            => 'Finished Goods',
            'product_category_id'     => $category->id,
            'base_uom_id'             => $uom0->id,
            'purchase_price'          => 10,
            'selling_price'           => 20,
            'gst_applicable'          => '0',
            'cess_applicable'         => '1',
            'cess_rate'               => '99',
            'shelf_life_applicable'   => '0',
            'opening_stock_available' => '1',
            'opening_stock_rows'      => [
                [
                    'lot_number'          => 'DUP-LOT-01',
                    'quantity'            => '10.5',
                    'mfg_date'            => '2026-10-10',
                    'expiry_date'         => '2026-10-01',
                    'warehouse_id'        => $detailedWh->id,
                    'storage_location_id' => $nonInvLoc->id,
                ],
                [
                    'lot_number'          => 'DUP-LOT-01',
                    'quantity'            => '5',
                    'warehouse_id'        => $detailedWh->id,
                    'storage_location_id' => '',
                ],
            ],
            'rack_number'             => 'R-01',
            'min_stock'               => 1,
            'status'                  => 'Active',
        ]);
        $res2->assertStatus(422)->assertJsonValidationErrors([
            'opening_stock_rows.0.quantity',
            'opening_stock_rows.0.expiry_date',
            'opening_stock_rows.0.storage_location_id',
            'opening_stock_rows.1.lot_number',
            'opening_stock_rows.1.storage_location_id',
        ]);

        // 3. When gst_applicable=0 and shelf_life_applicable=0, gst_rate=0, cess_applicable=false, cess_rate=null, shelf_life=null
        $res3 = $this->postJson(route('masters.products.store'), [
            'name'                  => 'Non GST Non Shelf Product ' . uniqid(),
            'product_type'          => 'Finished Goods',
            'product_category_id'   => $category->id,
            'base_uom_id'           => $uom0->id,
            'purchase_price'        => 10,
            'selling_price'         => 20,
            'gst_applicable'        => '0',
            'gst_rate'              => '18',
            'cess_applicable'       => '1',
            'cess_rate'             => '5',
            'shelf_life_applicable' => '0',
            'shelf_life'            => '24',
            'rack_number'           => 'R-01',
            'min_stock'             => 1,
            'status'                => 'Active',
        ]);
        $res3->assertStatus(200)->assertJson(['success' => true]);
        $saved = Product::where('name', 'like', 'Non GST Non Shelf Product%')->latest('id')->firstOrFail();
        $this->assertFalse($saved->gst_applicable);
        $this->assertEquals('0.00', $saved->gst_rate);
        $this->assertFalse($saved->cess_applicable);
        $this->assertNull($saved->cess_rate);
        $this->assertFalse($saved->shelf_life_applicable);
        $this->assertNull($saved->shelf_life);
    }

    public function test_edit_mode_displays_readonly_stock_and_remains_immutable_on_update(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $wh = Warehouse::where('status', 'Active')->firstOrFail();

        $product = Product::create([
            'product_code'        => 'PRD-IMM-' . uniqid(),
            'name'                => 'Immutable Stock Product',
            'product_category_id' => $category->id,
            'product_type'        => 'Legacy Custom Type',
            'base_uom_id'         => $uom->id,
            'purchase_price'      => 100,
            'selling_price'       => 150,
            'gst_applicable'      => true,
            'gst_rate'            => 12,
            'rack_number'         => 'LEGACY-RACK-77',
            'min_stock'           => 5,
            'moq'                 => 10,
            'status'              => 'Active',
        ]);

        $lot = StockLot::create([
            'lot_number'    => 'LOT-IMM-' . uniqid(),
            'product_id'    => $product->id,
            'warehouse_id'  => $wh->id,
            'received_qty'  => 40,
            'available_qty' => 40,
            'unit_cost'     => 100,
            'qc_status'     => 'QC Approved',
            'status'        => 'Active',
        ]);

        $editRes = $this->get(route('masters.products.edit', $product));
        $editRes->assertStatus(200)
            ->assertSee('Use Stock Adjustment to change stock.')
            ->assertSee($lot->lot_number)
            ->assertSee('LEGACY-RACK-77')
            ->assertDontSee('name="product_type"', false)
            ->assertDontSee('name="min_stock"', false)
            ->assertDontSee('name="purchase_price"', false)
            ->assertDontSee('name="opening_stock_available"', false)
            ->assertDontSee('name="opening_stock_rows', false);

        // Attempt to inject opening_stock_rows on PUT must NOT create/modify StockLot or StockLedger
        $lotCountBefore = StockLot::where('product_id', $product->id)->count();
        $ledgerCountBefore = StockLedger::where('product_id', $product->id)->count();

        $updateRes = $this->putJson(route('masters.products.update', $product), [
            'name'                    => 'Immutable Stock Product Updated',
            'product_type'            => 'Legacy Custom Type',
            'product_category_id'     => $category->id,
            'base_uom_id'             => $uom->id,
            'purchase_price'          => 110,
            'selling_price'           => 175,
            'gst_applicable'          => '1',
            'gst_rate'                => '18',
            'cess_applicable'         => '1',
            'cess_rate'               => '1.5',
            'default_warehouse_id'    => $wh->id,
            'rack_number'             => 'LEGACY-RACK-77',
            'min_stock'               => 8,
            'moq'                     => 20,
            'shelf_life_applicable'   => '1',
            'shelf_life'              => 90,
            'shelf_life_unit'         => 'Days',
            'remarks'                 => 'Updated remark',
            'status'                  => 'Active',
            'opening_stock_available' => '1',
            'opening_stock_rows'      => [[
                'lot_number'   => 'LOT-INJECTED-EDIT',
                'quantity'     => 500,
                'warehouse_id' => $wh->id,
            ]],
        ]);

        $updateRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertEquals($lotCountBefore, StockLot::where('product_id', $product->id)->count());
        $this->assertEquals($ledgerCountBefore, StockLedger::where('product_id', $product->id)->count());
        $this->assertDatabaseMissing('stock_lots', ['lot_number' => 'LOT-INJECTED-EDIT']);

        $product->refresh();
        $this->assertEquals(20.0, (float) $product->moq);
        $this->assertEquals('1.50', $product->cess_rate);
        $this->assertEquals($wh->id, $product->default_warehouse_id);
        $this->assertEquals(90, $product->shelf_life);
        $this->assertEquals('Days', $product->shelf_life_unit);
        $this->assertEquals(90, $product->shelfLifeDays());
        $this->assertEquals('Updated remark', $product->remarks);
    }

    public function test_create_and_update_without_removed_fields_and_hidden_on_show_and_index(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $name = 'Minimal UI Product ' . uniqid();

        $storeRes = $this->postJson(route('masters.products.store'), [
            'name'                => $name,
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'selling_price'       => '399.00',
            'gst_applicable'      => '1',
            'gst_rate'            => '18',
            'rack_number'         => 'R-01',
            'status'              => 'Active',
        ]);
        $storeRes->assertStatus(200)->assertJson(['success' => true]);

        $product = Product::where('name', $name)->firstOrFail();
        $this->assertSame('Finished Goods', $product->product_type);
        $this->assertEquals('0.0000', $product->min_stock);
        $this->assertEquals('0.00', $product->purchase_price);

        $this->get(route('masters.products.index'))
            ->assertStatus(200)
            ->assertSee($name)
            ->assertDontSee('<th>Material Type</th>', false)
            ->assertDontSee('Purchase / Selling')
            ->assertDontSee('Buy: ₹');

        $this->get(route('masters.products.show', $product))
            ->assertStatus(200)
            ->assertSee($name)
            ->assertSee('399.00')
            ->assertDontSee('Material Type')
            ->assertDontSee('Purchase Price')
            ->assertDontSee('Min Order Alert Qty');

        $this->putJson(route('masters.products.update', $product), [
            'name'                => $name . ' Updated',
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'selling_price'       => '449.00',
            'gst_applicable'      => '1',
            'gst_rate'            => '12',
            'rack_number'         => 'R-02',
            'status'              => 'Active',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $product->refresh();
        $this->assertSame($name . ' Updated', $product->name);
        $this->assertEquals('449.00', $product->selling_price);
    }
}
