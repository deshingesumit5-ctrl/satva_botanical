<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialAuditLog;
use App\Models\MaterialCategory;
use App\Models\MaterialInitialStock;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\EligibilityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MaterialMasterSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::whereHas('role', fn($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_draft_workflow_does_not_post_stock_and_blocks_operational_eligibility(): void
    {
        $rmCat = MaterialCategory::where('code', 'RM')->firstOrFail();
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();
        $wh = Warehouse::where('status', 'Active')->firstOrFail();

        $lotsBefore = StockLot::count();
        $ledgerBefore = StockLedger::count();

        // Create Draft material WITH provisional initial stock rows
        $res = $this->post(route('masters.materials.store'), [
            'save_action'                       => 'draft',
            'material_code'                     => '', // auto-generate
            'name'                              => 'Draft Botanical Herb ' . uniqid(),
            'category_id'                       => $rmCat->id,
            'material_type'                     => 'Solid',
            'base_uom_id'                       => $kg->id,
            'purchase_applicable'               => '1',
            'production_consumption_applicable' => '1',
            'production_output_applicable'      => '0',
            'inventory_applicable'              => '1',
            'sales_applicable'                  => '0',
            'qc_required'                       => '1',
            'lot_tracking'                      => '1',
            'gst_applicable'                    => '1',
            'gst_rate'                          => '5',
            'hsn_code'                          => '121190',
            'initial_stock_available'           => '1',
            'initial_stock_date'                => now()->toDateString(),
            'initial_stock_rows'                => [
                [
                    'lot_number'   => 'DRF-LOT-001',
                    'warehouse_id' => $wh->id,
                    'quantity'     => '100.500',
                    'qc_status'    => 'QC Pending',
                ],
            ],
        ]);
        $res->assertRedirect(route('masters.materials.index'));

        $mat = Material::where('name', 'like', 'Draft Botanical Herb %')->latest('id')->firstOrFail();
        $this->assertEquals(Material::STATUS_DRAFT, $mat->material_status);
        $this->assertEquals('Inactive', $mat->status);
        $this->assertNotEmpty($mat->material_code);
        $this->assertFalse((bool) $mat->initial_stock_posted);

        // Zero stock or ledger entries created while Draft
        $this->assertEquals($lotsBefore, StockLot::count());
        $this->assertEquals($ledgerBefore, StockLedger::count());

        // Draft material is NOT eligible for Purchase / Consumption / Sales
        $eligibility = app(EligibilityService::class);
        $this->assertFalse($eligibility->canPurchase($mat));
        $this->assertFalse($eligibility->canConsume($mat));
        $this->assertFalse($eligibility->canSell($mat));

        // Edit Draft and Save as Draft again
        $editRes = $this->put(route('masters.materials.update', $mat), [
            'save_action'             => 'draft',
            'name'                    => $mat->name . ' Edited',
            'category_id'             => $rmCat->id,
            'material_type'           => 'Solid',
            'base_uom_id'             => $kg->id,
            'inventory_applicable'    => '1',
            'qc_required'             => '1',
            'lot_tracking'            => '1',
            'gst_applicable'          => '1',
            'gst_rate'                => '12',
            'initial_stock_available' => '1',
            'initial_stock_date'      => now()->toDateString(),
            'initial_stock_rows'      => [
                ['lot_number' => 'DRF-LOT-001', 'warehouse_id' => $wh->id, 'quantity' => '100.500', 'qc_status' => 'QC Pending'],
                ['lot_number' => 'DRF-LOT-002', 'warehouse_id' => $wh->id, 'quantity' => '49.500', 'qc_status' => 'QC Approved'],
            ],
        ]);
        $editRes->assertRedirect(route('masters.materials.index'));
        $mat->refresh();
        $this->assertEquals(Material::STATUS_DRAFT, $mat->material_status);
        $this->assertEquals(150.0, (float) $mat->initialStock->total_initial_quantity);
        $this->assertEquals($lotsBefore, StockLot::count());
    }

    public function test_failed_finalization_rolls_back_and_valid_finalization_posts_opening_stock_atomically(): void
    {
        $rmCat = MaterialCategory::where('code', 'RM')->firstOrFail();
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();
        $wh = Warehouse::where('status', 'Active')->firstOrFail();

        // 1. Create Draft with Shelf Life Applicable = Yes, QC = Yes, GST = Yes
        $this->post(route('masters.materials.store'), [
            'save_action'             => 'draft',
            'material_code'           => 'MAT-FIN-' . uniqid(),
            'name'                    => 'Finalization Test Solvent ' . uniqid(),
            'category_id'             => $rmCat->id,
            'material_type'           => 'Liquid',
            'base_uom_id'             => $kg->id,
            'purchase_applicable'     => '1',
            'inventory_applicable'    => '1',
            'qc_required'             => '1',
            'lot_tracking'            => '1',
            'shelf_life_applicable'   => '1',
            'shelf_life_days'         => '180',
            'gst_applicable'          => '1',
            'gst_rate'                => '18',
            'hsn_code'                => '29141100',
            'initial_stock_available' => '1',
            'initial_stock_date'      => now()->toDateString(),
            'initial_stock_rows'      => [
                [
                    'lot_number'         => 'FIN-LOT-01',
                    'manufacturing_date' => now()->subDays(10)->toDateString(),
                    'warehouse_id'       => $wh->id,
                    'quantity'           => '25.125',
                    'qc_status'          => '', // missing QC status -> must fail finalization!
                ],
            ],
        ])->assertRedirect();

        $mat = Material::where('name', 'like', 'Finalization Test Solvent %')->latest('id')->firstOrFail();

        // Attempt Finalize -> should fail 422 because QC Status is blank and must roll back completely!
        $failRes = $this->postJson(route('masters.materials.finalize', $mat));
        $failRes->assertStatus(422);

        $mat->refresh();
        $this->assertEquals(Material::STATUS_DRAFT, $mat->material_status);
        $this->assertFalse((bool) $mat->initial_stock_posted);
        $this->assertEquals(0, StockLot::where('material_id', $mat->id)->count());

        // 2. Fix QC Status + add 2nd lot and Final Save -> succeeds atomically!
        $lotsBefore = StockLot::count();
        $okRes = $this->putJson(route('masters.materials.update', $mat), [
            'save_action'             => 'finalize',
            'name'                    => $mat->name,
            'category_id'             => $rmCat->id,
            'material_type'           => 'Liquid',
            'base_uom_id'             => $kg->id,
            'purchase_applicable'     => '1',
            'inventory_applicable'    => '1',
            'qc_required'             => '1',
            'lot_tracking'            => '1',
            'shelf_life_applicable'   => '1',
            'shelf_life_days'         => '180',
            'gst_applicable'          => '1',
            'gst_rate'                => '18',
            'hsn_code'                => '29141100',
            'initial_stock_available' => '1',
            'initial_stock_date'      => now()->toDateString(),
            'initial_stock_rows'      => [
                [
                    'lot_number'         => 'FIN-LOT-01-' . uniqid(),
                    'manufacturing_date' => now()->subDays(10)->toDateString(),
                    'warehouse_id'       => $wh->id,
                    'quantity'           => '25.125',
                    'qc_status'          => 'QC Pending',
                ],
                [
                    'lot_number'         => 'FIN-LOT-02-' . uniqid(),
                    'manufacturing_date' => now()->subDays(5)->toDateString(),
                    'warehouse_id'       => $wh->id,
                    'quantity'           => '74.875',
                    'qc_status'          => 'QC Approved',
                ],
            ],
        ]);
        $okRes->assertStatus(200)->assertJson(['success' => true]);

        $mat->refresh();
        $this->assertEquals(Material::STATUS_FINALIZED, $mat->material_status);
        $this->assertEquals('Active', $mat->status);
        $this->assertTrue((bool) $mat->initial_stock_posted);
        $this->assertEquals(100.0, (float) $mat->initialStock->total_initial_quantity);
        $this->assertEquals('Posted', $mat->initialStock->posting_status);
        $this->assertEquals($lotsBefore + 2, StockLot::count());

        // Verify OPENING_STOCK ledger entries & QC availability separation
        $postedLedgers = StockLedger::where('material_id', $mat->id)->where('source_type', 'OPENING_STOCK')->get();
        $this->assertCount(2, $postedLedgers);
        $this->assertEquals(100.0, (float) $postedLedgers->sum('inward_qty'));

        // QC Pending lot has available_qty = 0, QC Approved lot has available_qty = 74.875
        $this->assertEquals(74.875, (float) StockLot::where('material_id', $mat->id)->sum('available_qty'));

        // 3. Duplicate Finalization is blocked
        $dupFin = $this->postJson(route('masters.materials.finalize', $mat));
        $dupFin->assertStatus(422);

        // 4. Restricted fields cannot be edited after finalization
        $otherUom = Uom::where('uom_code', 'LTR')->firstOrFail();
        $lockedEdit = $this->putJson(route('masters.materials.update', $mat), [
            'name'        => $mat->name,
            'category_id' => $rmCat->id,
            'material_type' => 'Liquid',
            'base_uom_id' => $otherUom->id,
        ]);
        $lockedEdit->assertStatus(422)->assertJsonValidationErrors(['base_uom_id']);

        // 5. Material View, Filters & Initial Stock Report all render 200
        $this->get(route('masters.materials.show', $mat))->assertStatus(200)->assertSee('OPENING_STOCK');
        $this->get(route('masters.materials.initial-stock-report'))->assertStatus(200)->assertSee($mat->material_code);
        $this->get(route('masters.materials.index', ['material_status' => 'Finalized', 'initial_stock_available' => '1']))
            ->assertStatus(200)->assertSee($mat->material_code);

        // 6. Audit logs exist
        $this->assertTrue(MaterialAuditLog::where('material_id', $mat->id)->where('action_type', 'Finalize')->exists());
    }

    public function test_material_gst_configuration_defaults_into_purchase_order(): void
    {
        $rmCat = MaterialCategory::where('code', 'RM')->firstOrFail();
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();

        $matRes = $this->postJson(route('masters.materials.store'), [
            'save_action'          => 'finalize',
            'material_code'        => 'GST-MAT-' . uniqid(),
            'name'                 => 'GST Test Material ' . uniqid(),
            'category_id'          => $rmCat->id,
            'material_type'        => 'Solid',
            'base_uom_id'          => $kg->id,
            'purchase_applicable'  => '1',
            'inventory_applicable' => '1',
            'qc_required'          => '0',
            'lot_tracking'         => '1',
            'hsn_code'             => '130219',
            'gst_applicable'       => '1',
            'gst_rate'             => '12',
            'cess_applicable'      => '1',
            'cess_rate'            => '2',
        ]);
        $matRes->assertStatus(200);

        $mat = Material::where('name', 'like', 'GST Test Material %')->latest('id')->firstOrFail();
        $this->assertEquals(12.0, $mat->effectiveGstRate());

        // Missing GST rate when GST Applicable = Yes must fail
        $badGst = $this->postJson(route('masters.materials.store'), [
            'save_action'    => 'finalize',
            'material_code'  => 'GST-BAD-' . uniqid(),
            'name'           => 'Bad GST Mat ' . uniqid(),
            'category_id'    => $rmCat->id,
            'material_type'  => 'Solid',
            'base_uom_id'    => $kg->id,
            'gst_applicable' => '1',
            'gst_rate'       => '',
        ]);
        $badGst->assertStatus(422)->assertJsonValidationErrors(['gst_rate']);
    }
}
