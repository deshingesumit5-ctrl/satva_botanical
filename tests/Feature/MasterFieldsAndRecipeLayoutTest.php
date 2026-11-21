<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\Batch;
use App\Models\BatchParameterReading;
use App\Models\Material;
use App\Models\Parameter;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Recipe;
use App\Models\RecipeParameter;
use App\Models\RecipeStage;
use App\Models\RecipeVersion;
use App\Models\Stage;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProductionService;
use App\Services\RecipeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MasterFieldsAndRecipeLayoutTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    }

    public function test_product_create_with_sku_autogeneration_and_opening_stock_and_none_on_edit(): void
    {
        $category = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();
        $fgWarehouse = Warehouse::where('status', 'Active')->where('type', 'Finished Goods')->firstOrFail();

        $res = $this->actingAs($this->admin)->postJson(route('masters.products.store'), [
            'name'                => 'Ashwagandha Root Extract 5%',
            'product_type'        => 'Finished Goods',
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'hsn_code'            => '13021990',
            'product_code'        => '',
            'opening_quantity'    => 125.5,
            'opening_lot_no'      => 'LOT-ASH-OPEN-01',
            'purchase_price'      => 450.25,
            'selling_price'       => 890.00,
            'gst_rate'            => 12,
            'part_number'         => 'PN-101',
            'rack_number'         => 'R-14',
            'status'              => 'Active',
            'min_stock'           => 25,
            'description'         => 'Standardized Ashwagandha extract',
        ]);

        $res->assertStatus(200)->assertJson(['success' => true]);

        $product = Product::where('name', 'Ashwagandha Root Extract 5%')->firstOrFail();
        $this->assertNotEmpty($product->product_code);
        $this->assertEquals('Finished Goods', $product->product_type);
        $this->assertEquals('450.25', $product->purchase_price);
        $this->assertEquals('890.00', $product->selling_price);
        $this->assertEquals('12.00', $product->gst_rate);
        $this->assertEquals('PN-101', $product->part_number);
        $this->assertEquals('R-14', $product->rack_number);

        $lot = StockLot::where('product_id', $product->id)->where('lot_number', 'LOT-ASH-OPEN-01')->first();
        $this->assertNotNull($lot);
        $this->assertEquals($fgWarehouse->id, $lot->warehouse_id);
        $this->assertEquals(125.5, (float) $lot->available_qty);
        $this->assertEquals('Released', $lot->qc_status);

        $ledger = StockLedger::where('stock_lot_id', $lot->id)->where('transaction_type', 'Opening Stock')->first();
        $this->assertNotNull($ledger);
        $this->assertEquals(125.5, (float) $ledger->inward_qty);

        $audit = AuditTrail::where('record_reference', $lot->lot_number)->where('action', 'opening_stock_entry')->first();
        $this->assertNotNull($audit);

        // Edit must NOT create duplicate stock lot or ledger even if opening fields are passed
        $lotCountBefore = StockLot::where('product_id', $product->id)->count();
        $ledgerCountBefore = StockLedger::where('product_id', $product->id)->count();

        $editRes = $this->actingAs($this->admin)->putJson(route('masters.products.update', $product), [
            'name'                => 'Ashwagandha Root Extract 5% Updated',
            'product_type'        => 'Finished Goods',
            'product_category_id' => $category->id,
            'base_uom_id'         => $uom->id,
            'hsn_code'            => '13021990',
            'opening_quantity'    => 999,
            'opening_lot_no'      => 'LOT-SHOULD-NOT-CREATE',
            'purchase_price'      => 460.00,
            'selling_price'       => 910.00,
            'gst_rate'            => 18,
            'part_number'         => 'PN-102',
            'rack_number'         => 'R-15',
            'status'              => 'Active',
            'min_stock'           => 30,
        ]);

        $editRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertEquals($lotCountBefore, StockLot::where('product_id', $product->id)->count());
        $this->assertEquals($ledgerCountBefore, StockLedger::where('product_id', $product->id)->count());
        $this->assertDatabaseMissing('stock_lots', ['lot_number' => 'LOT-SHOULD-NOT-CREATE']);
    }

    public function test_stage_create_and_edit_with_parameters_and_recipe_automatic_parameter_lifecycle(): void
    {
        $p1 = Parameter::create([
            'code'           => 'PRM-TST-1-' . uniqid(),
            'name'           => 'Brix Level',
            'parameter_type' => 'Numeric',
            'uom'            => 'Brix',
            'status'         => 'Active',
        ]);
        $p2 = Parameter::create([
            'code'           => 'PRM-TST-2-' . uniqid(),
            'name'           => 'Vacuum Gauge',
            'parameter_type' => 'Numeric',
            'uom'            => 'mmHg',
            'status'         => 'Active',
        ]);
        $p3 = Parameter::create([
            'code'           => 'PRM-TST-3-' . uniqid(),
            'name'           => 'Stirrer RPM',
            'parameter_type' => 'Numeric',
            'uom'            => 'RPM',
            'status'         => 'Active',
        ]);

        // Create repeatable stage with 2 parameters
        $createRes = $this->actingAs($this->admin)->postJson(route('masters.stages.store'), [
            'stage_name'           => 'Multi-Stage Percolation',
            'category'             => 'Processing',
            'qc_available'         => '0',
            'allow_multiple_entry' => '1',
            'equipment_mandatory'  => '0',
            'input_type'           => 'Dry Herb',
            'output_type'          => 'Miscella',
            'description'          => 'Percolation remarks',
            'has_parameter_ids'    => '1',
            'parameter_ids'        => [$p2->id, $p1->id],
            'status'               => 'Active',
        ]);
        $createRes->assertStatus(200)->assertJson(['success' => true]);

        $stage = Stage::where('stage_name', 'Multi-Stage Percolation')->firstOrFail();
        $this->assertFalse($stage->qc_available);
        $this->assertTrue($stage->allow_multiple_entry);
        $this->assertFalse($stage->equipment_mandatory);
        $this->assertEquals('Dry Herb', $stage->input_type);
        $this->assertEquals('Miscella', $stage->output_type);
        $this->assertEquals([$p2->id, $p1->id], $stage->parameters()->pluck('parameters.id')->all());

        // Create non-repeatable stage
        $singleRes = $this->actingAs($this->admin)->postJson(route('masters.stages.store'), [
            'stage_name'           => 'Final Sieving Single',
            'category'             => 'Separation',
            'qc_available'         => '1',
            'allow_multiple_entry' => '0',
            'equipment_mandatory'  => '1',
            'has_parameter_ids'    => '1',
            'parameter_ids'        => [$p1->id],
            'status'               => 'Active',
        ]);
        $singleRes->assertStatus(200);
        $singleStage = Stage::where('stage_name', 'Final Sieving Single')->firstOrFail();
        $this->assertFalse($singleStage->allow_multiple_entry);

        // Create Draft Recipe
        $product = Product::firstOrFail();
        $uom = Uom::where('uom_code', 'KG')->first() ?? Uom::firstOrFail();
        $recipe = Recipe::create([
            'recipe_code' => 'RCP-AUTO-' . uniqid(),
            'name'        => 'Auto Param Test Recipe',
            'product_id'  => $product->id,
            'status'      => 'Draft',
        ]);
        $version = RecipeVersion::create([
            'recipe_id'            => $recipe->id,
            'version_number'       => 'V1.0',
            'reference_batch_size' => 100,
            'batch_uom_id'         => $uom->id,
            'effective_from'       => now()->toDateString(),
            'status'               => 'Draft',
        ]);
        $recipe->update(['current_version_id' => $version->id]);

        // Adding a stage with Allow Multiple Entry = No twice MUST be blocked
        $blockedRes = $this->actingAs($this->admin)->postJson(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 2]), [
            'stages'           => [$singleStage->id, $singleStage->id],
            'recipe_stage_ids' => ['', ''],
        ]);
        $blockedRes->assertStatus(422);

        // Adding repeatable stage twice creates 2 independent RecipeStage occurrences + 2 independent copies of parameters
        $step2Res = $this->actingAs($this->admin)->postJson(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 2]), [
            'stages'           => [$stage->id, $stage->id],
            'recipe_stage_ids' => ['', ''],
        ]);
        $step2Res->assertStatus(200)->assertJson(['success' => true]);

        $occ1 = RecipeStage::where('recipe_version_id', $version->id)->where('occurrence_no', 1)->firstOrFail();
        $occ2 = RecipeStage::where('recipe_version_id', $version->id)->where('occurrence_no', 2)->firstOrFail();

        $this->assertFalse($occ1->qc_required); // defaulted from stage qc_available = 0
        $this->assertEquals([$p2->id, $p1->id], $occ1->parameters()->pluck('parameter_id')->all());
        $this->assertEquals([$p2->id, $p1->id], $occ2->parameters()->pluck('parameter_id')->all());
        $this->assertNull($occ1->parameters()->first()->min_value);
        $this->assertNull($occ1->parameters()->first()->max_value);
        $this->assertFalse($occ1->parameters()->first()->is_mandatory);

        // Step 4 renders tabs with the automatic parameters
        $step4Get = $this->actingAs($this->admin)->get(route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 4]));
        $step4Get->assertStatus(200)->assertSee('Vacuum Gauge')->assertSee('Brix Level');

        // Editing ranges on occurrence 1 does NOT affect occurrence 2
        $occ1Params = $occ1->parameters()->get();
        $this->actingAs($this->admin)->post(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 4]), [
            'parameters' => [
                $occ1->id => [
                    ['parameter_id' => $occ1Params[0]->parameter_id, 'min_value' => '10', 'max_value' => '50', 'is_mandatory' => '1'],
                    ['parameter_id' => $occ1Params[1]->parameter_id, 'min_value' => '5', 'max_value' => '25'],
                ],
                $occ2->id => [
                    ['parameter_id' => $p2->id, 'min_value' => '', 'max_value' => ''],
                    ['parameter_id' => $p1->id, 'min_value' => '', 'max_value' => ''],
                ],
            ],
        ])->assertRedirect();

        $this->assertEquals('10', $occ1->parameters()->where('parameter_id', $p2->id)->first()->min_value);
        $this->assertNull($occ2->parameters()->where('parameter_id', $p2->id)->first()->min_value);

        // Removing occurrence 2 removes its parameter rows and keeps occurrence 1 intact
        $this->actingAs($this->admin)->postJson(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 2]), [
            'stages'           => [$stage->id],
            'recipe_stage_ids' => [$occ1->id],
        ])->assertStatus(200);

        $this->assertDatabaseMissing('recipe_stages', ['id' => $occ2->id]);
        $this->assertEquals(0, RecipeParameter::where('recipe_stage_id', $occ2->id)->count());
        $this->assertEquals(2, RecipeParameter::where('recipe_stage_id', $occ1->id)->count());

        // Editing Stage Master parameters later does NOT change existing recipe
        $this->actingAs($this->admin)->putJson(route('masters.stages.update', $stage), [
            'stage_name'        => 'Multi-Stage Percolation',
            'category'          => 'Processing',
            'has_parameter_ids' => '1',
            'parameter_ids'     => [$p3->id],
            'status'            => 'Active',
        ])->assertStatus(200);

        $this->assertEquals([$p3->id], $stage->fresh()->parameters()->pluck('parameters.id')->all());
        $this->assertEquals([$p2->id, $p1->id], $occ1->fresh()->parameters()->pluck('parameter_id')->all());

        // Creating a new recipe version copies from previous version, not from Stage Master
        $v2 = app(RecipeService::class)->createNewVersion($version->fresh(), 'V2.0', $this->admin->id);
        $v2Stage1 = $v2->stages()->firstOrFail();
        $this->assertEquals([$p2->id, $p1->id], $v2Stage1->parameters()->pluck('parameter_id')->all());
    }

    public function test_supplier_create_with_all_fields_and_validations(): void
    {
        $material = Material::where('status', 'Active')->firstOrFail();
        $product = Product::where('status', 'Active')->firstOrFail();

        // Validation failures: bad GSTIN, PAN, mobile, IFSC, MICR, account_no, opening_balance (3 decimals), missing products
        $invalidRes = $this->actingAs($this->admin)->postJson(route('masters.suppliers.store'), [
            'name'            => 'Invalid Test Supplier',
            'contact_person'  => 'Tester',
            'mobile'          => '12345',
            'state'           => 'Maharashtra',
            'address'         => 'MIDC Plot 1',
            'products'        => [],
            'gstin'           => 'BADGSTIN',
            'status'          => 'Active',
            'pan'             => 'BADPAN',
            'opening_balance' => '100.123',
            'account_no'      => '1234',
            'ifsc_code'       => 'BADIFSC',
            'micr_code'       => '12345',
        ]);
        $invalidRes->assertStatus(422)->assertJsonValidationErrors([
            'mobile',
            'products',
            'gstin',
            'pan',
            'opening_balance',
            'account_no',
            'ifsc_code',
            'micr_code',
        ]);

        // Valid full create
        $validRes = $this->actingAs($this->admin)->postJson(route('masters.suppliers.store'), [
            'name'            => 'Sahyadri Botanicals Pvt Ltd',
            'contact_person'  => 'Rohan Kulkarni',
            'mobile'          => '9876501234',
            'state'           => 'Maharashtra',
            'address'         => 'Plot 22, MIDC Satpur',
            'landmark'        => 'Near Water Tank',
            'products'        => ["material:{$material->id}", "product:{$product->id}"],
            'gstin'           => '27AABCS1429B1Z5',
            'status'          => 'Active',
            'pan'             => 'AABCS1429B',
            'opening_balance' => '15250.50',
            'remarks'         => 'Preferred herb supplier',
            'bank_name'       => 'HDFC Bank',
            'account_no'      => '50200012345678',
            'ifsc_code'       => 'HDFC0001234',
            'micr_code'       => '422240002',
            'branch_name'     => 'Satpur MIDC',
            'branch_city'     => 'Nashik',
            'account_type'    => 'Current',
            'email'           => 'contact@sahyadri.in',
            'payment_terms'   => '30 Days',
            'city'            => 'Nashik',
            'pincode'         => '422007',
        ]);
        $validRes->assertStatus(200)->assertJson(['success' => true]);

        $supplier = Supplier::where('name', 'Sahyadri Botanicals Pvt Ltd')->firstOrFail();
        $this->assertNotEmpty($supplier->code);
        $this->assertEquals('Maharashtra', $supplier->state);
        $this->assertEquals('15250.50', $supplier->opening_balance);
        $this->assertEquals('HDFC0001234', $supplier->ifsc_code);
        $this->assertEquals('Current', $supplier->account_type);
        $this->assertEquals(2, $supplier->items()->count());

        // Duplicate company name + GSTIN rejected
        $dupRes = $this->actingAs($this->admin)->postJson(route('masters.suppliers.store'), [
            'name'           => 'Sahyadri Botanicals Pvt Ltd',
            'contact_person' => 'Another',
            'mobile'         => '9876501235',
            'state'          => 'Maharashtra',
            'address'        => 'Plot 23',
            'products'       => ["material:{$material->id}"],
            'gstin'          => '27AABCS1429B1Z5',
            'status'         => 'Active',
        ]);
        $dupRes->assertStatus(422)->assertJsonValidationErrors(['name', 'gstin']);
    }

    public function test_existing_records_open_and_save_cleanly(): void
    {
        $product = Product::firstOrFail();
        $stage = Stage::firstOrFail();
        $supplier = Supplier::firstOrFail();

        $this->actingAs($this->admin)->get(route('masters.products.edit', $product))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('masters.products.show', $product))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('masters.stages.edit', $stage))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('masters.stages.show', $stage))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('masters.suppliers.edit', $supplier))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('masters.suppliers.show', $supplier))->assertStatus(200);
    }

    public function test_recipe_activation_and_batch_stage_execution_shows_automatic_parameters_and_equipment_flag(): void
    {
        $p1 = Parameter::firstOrCreate(
            ['code' => 'PARAM-QA-TEMP'],
            ['name' => 'QA Extraction Temp', 'parameter_type' => 'Numeric', 'uom' => 'C', 'status' => 'Active']
        );

        $this->actingAs($this->admin)->postJson(route('masters.stages.store'), [
            'stage_name'           => 'QA Auto Execution Stage',
            'category'             => 'Processing',
            'qc_available'         => '0',
            'allow_multiple_entry' => '1',
            'equipment_mandatory'  => '0',
            'has_parameter_ids'    => '1',
            'parameter_ids'        => [$p1->id],
            'status'               => 'Active',
        ])->assertStatus(200);

        $stage = Stage::where('stage_name', 'QA Auto Execution Stage')->firstOrFail();
        $product = Product::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('uom_code', 'KG')->first() ?? Uom::firstOrFail();

        $recipe = Recipe::create([
            'recipe_code' => 'RCP-E2E-' . uniqid(),
            'name'        => 'E2E Auto Param Recipe',
            'product_id'  => $product->id,
            'status'      => 'Draft',
        ]);
        $version = RecipeVersion::create([
            'recipe_id'            => $recipe->id,
            'version_number'       => 'V1.0',
            'reference_batch_size' => 100,
            'batch_uom_id'         => $uom->id,
            'effective_from'       => now()->toDateString(),
            'status'               => 'Draft',
        ]);
        $recipe->update(['current_version_id' => $version->id]);

        // Step 2 UI & Save -> automatic parameters copied
        $step2Get = $this->actingAs($this->admin)->get(route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 2]));
        $step2Get->assertStatus(200)->assertSee('Available Stages')->assertSee('Recipe Flow');

        $this->actingAs($this->admin)->postJson(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 2]), [
            'stages'           => [$stage->id],
            'recipe_stage_ids' => [''],
        ])->assertStatus(200);

        $rs1 = RecipeStage::where('recipe_version_id', $version->id)->where('sequence_no', 1)->firstOrFail();
        $this->assertEquals(1, $rs1->parameters()->count());

        // Step 4 UI & Save parameter range
        $step4Get = $this->actingAs($this->admin)->get(route('recipe.builder.step', ['recipe' => $recipe->id, 'step' => 4]));
        $step4Get->assertStatus(200)->assertSee('QA Extraction Temp')->assertSee('table-responsive-cards');

        $this->actingAs($this->admin)->post(route('recipe.builder.save-step', ['recipe' => $recipe->id, 'step' => 4]), [
            'parameters' => [
                $rs1->id => [
                    ['parameter_id' => $p1->id, 'min_value' => '50', 'max_value' => '70', 'is_mandatory' => '1'],
                ],
            ],
        ])->assertRedirect();

        // Activate recipe version
        $activateRes = $this->actingAs($this->admin)->post(route('recipe.activate', $recipe));
        $activateRes->assertRedirect();
        $this->assertEquals('Active', $recipe->fresh()->status);

        // Create & start Batch, open Stage Execution
        $batch = Batch::create([
            'batch_number'       => 'BAT-E2E-' . uniqid(),
            'product_id'         => $product->id,
            'recipe_id'          => $recipe->id,
            'recipe_version_id'  => $version->id,
            'planned_qty'        => 100,
            'uom_id'             => $uom->id,
            'production_date'    => now()->toDateString(),
            'planned_start_date' => now()->toDateString(),
            'planned_end_date'   => now()->addDay()->toDateString(),
            'supervisor_id'      => $this->admin->id,
            'supervisor_name'    => $this->admin->name,
            'operator_count'     => 1,
            'status'             => 'Planned',
        ]);

        app(ProductionService::class)->startBatch($batch, $this->admin->id);
        $exec = $batch->stageExecutions()->where('sequence_no', 1)->firstOrFail();

        $execRes = $this->actingAs($this->admin)->get(route('production.execution.show', $exec->batch));
        $execRes->assertStatus(200)
            ->assertSee('QA Extraction Temp')
            ->assertDontSee('<label class="form-label required">Vessel / Equipment</label>', false);

        $reading = BatchParameterReading::where('batch_stage_execution_id', $exec->id)->firstOrFail();
        $completeRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $batch->id, 'stageExecution' => $exec->id]),
            [
                'parameters' => [
                    $reading->id => ['id' => $reading->id, 'actual_value' => '60'],
                ],
            ]
        );
        $completeRes->assertStatus(200)->assertJson(['completed' => true]);
        $this->assertEquals('Completed', $exec->fresh()->status);
    }
}
