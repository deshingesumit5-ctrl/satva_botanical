<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchMaterialConsumption;
use App\Models\BatchParameterReading;
use App\Models\BatchStageOutput;
use App\Models\Material;
use App\Models\Parameter;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeMaterial;
use App\Models\RecipeParameter;
use App\Models\RecipeStage;
use App\Models\RecipeVersion;
use App\Models\Stage;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProductionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StageExecutionInventoryTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    }

    protected function createGingerScenario(bool $withMandatoryParam = false, bool $withOutput = false): array
    {
        $uomKg = Uom::where('uom_code', 'KG')->first() ?? Uom::firstOrFail();
        $uomKg->symbol = 'kg';
        $uomKg->save();

        $warehouse = Warehouse::where('status', 'Active')->firstOrFail();
        $product = Product::where('status', 'Active')->firstOrFail();
        $stages = Stage::where('status', 'Active')->take(2)->get();
        if ($stages->count() < 2) {
            $stages = Stage::take(2)->get();
        }

        $ginger = Material::create([
            'material_code' => 'MAT-GIN-' . uniqid(),
            'name' => 'Ginger',
            'material_category' => 'Raw',
            'material_type' => 'Solid',
            'base_uom_id' => $uomKg->id,
            'lot_tracking' => true,
            'qc_required' => false,
            'status' => 'Active',
        ]);

        $lot1 = StockLot::create([
            'lot_number' => 'GIN-001-' . uniqid(),
            'material_id' => $ginger->id,
            'warehouse_id' => $warehouse->id,
            'received_qty' => 100,
            'reserved_qty' => 0,
            'consumed_qty' => 0,
            'returned_qty' => 0,
            'available_qty' => 100,
            'unit_cost' => 120,
            'qc_status' => 'QC Approved',
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'status' => 'Active',
        ]);

        $lot2 = StockLot::create([
            'lot_number' => 'GIN-002-' . uniqid(),
            'material_id' => $ginger->id,
            'warehouse_id' => $warehouse->id,
            'received_qty' => 60,
            'reserved_qty' => 0,
            'consumed_qty' => 0,
            'returned_qty' => 0,
            'available_qty' => 60,
            'unit_cost' => 125,
            'qc_status' => 'QC Approved',
            'expiry_date' => now()->addMonths(9)->toDateString(),
            'status' => 'Active',
        ]);

        $expiredLot = StockLot::create([
            'lot_number' => 'GIN-EXP-' . uniqid(),
            'material_id' => $ginger->id,
            'warehouse_id' => $warehouse->id,
            'received_qty' => 40,
            'reserved_qty' => 0,
            'consumed_qty' => 0,
            'returned_qty' => 0,
            'available_qty' => 40,
            'unit_cost' => 100,
            'qc_status' => 'QC Approved',
            'expiry_date' => now()->subDays(2)->toDateString(),
            'status' => 'Active',
        ]);

        $recipe = Recipe::create([
            'recipe_code' => 'RCP-GIN-' . uniqid(),
            'name' => 'Ginger Extract Recipe',
            'product_id' => $product->id,
            'status' => 'Active',
        ]);

        $version = RecipeVersion::create([
            'recipe_id' => $recipe->id,
            'version_number' => 'V1.0',
            'reference_batch_size' => 100,
            'batch_uom_id' => $uomKg->id,
            'effective_from' => now()->toDateString(),
            'status' => 'Active',
        ]);

        $rs1 = RecipeStage::create([
            'recipe_version_id' => $version->id,
            'stage_id' => $stages[0]->id,
            'sequence_no' => 1,
            'occurrence_no' => 1,
            'is_mandatory' => true,
            'min_repetitions' => 1,
        ]);

        RecipeMaterial::create([
            'recipe_stage_id' => $rs1->id,
            'direction' => 'input',
            'material_id' => $ginger->id,
            'standard_qty' => 50,
            'uom_id' => $uomKg->id,
            'quantity_basis' => 'Reference Ratio',
            'is_mandatory' => true,
            'lot_tracking' => true,
            'multiple_lot_support' => true,
        ]);

        if ($withOutput) {
            RecipeMaterial::create([
                'recipe_stage_id' => $rs1->id,
                'direction' => 'output',
                'material_id' => $ginger->id,
                'output_type' => 'WIP',
                'standard_qty' => 45,
                'uom_id' => $uomKg->id,
                'quantity_basis' => 'Reference Ratio',
                'is_mandatory' => true,
            ]);
        }

        if ($withMandatoryParam) {
            $phParam = Parameter::firstOrCreate(
                ['code' => 'PARAM-PH-GIN'],
                ['name' => 'pH', 'parameter_type' => 'Numeric', 'uom' => 'pH', 'status' => 'Active']
            );
            RecipeParameter::create([
                'recipe_stage_id' => $rs1->id,
                'parameter_id' => $phParam->id,
                'target_value' => '7.0',
                'min_value' => '0',
                'max_value' => '14',
                'is_mandatory' => true,
                'deviation_action' => 'Warning',
            ]);
        }

        RecipeStage::create([
            'recipe_version_id' => $version->id,
            'stage_id' => $stages[1]->id,
            'sequence_no' => 2,
            'occurrence_no' => 1,
            'is_mandatory' => true,
            'min_repetitions' => 1,
        ]);

        $batch = Batch::create([
            'batch_number' => 'B-26/27-' . uniqid(),
            'product_id' => $product->id,
            'recipe_id' => $recipe->id,
            'recipe_version_id' => $version->id,
            'planned_qty' => 100,
            'uom_id' => $uomKg->id,
            'production_date' => now()->toDateString(),
            'planned_start_date' => now()->toDateString(),
            'planned_end_date' => now()->addDay()->toDateString(),
            'supervisor_id' => $this->admin->id,
            'supervisor_name' => $this->admin->name,
            'operator_count' => 1,
            'status' => 'Planned',
        ]);

        app(ProductionService::class)->startBatch($batch, $this->admin->id);

        $seq1 = $batch->stageExecutions()->where('sequence_no', 1)->firstOrFail();
        $seq2 = $batch->stageExecutions()->where('sequence_no', 2)->firstOrFail();

        return compact('ginger', 'lot1', 'lot2', 'expiredLot', 'batch', 'seq1', 'seq2', 'uomKg');
    }

    public function test_stage_execution_page_renders_redesigned_sections_and_live_lots_endpoint(): void
    {
        $ctx = $this->createGingerScenario(true, true);

        $res = $this->actingAs($this->admin)->get(route('production.execution.show', $ctx['batch']));
        $res->assertStatus(200);
        $res->assertSee('Stage Execution');
        $res->assertSee($ctx['batch']->batch_number);
        $res->assertSee('Input Materials');
        $res->assertSee('Ginger');
        $res->assertSee($ctx['lot1']->lot_number);
        $res->assertSee($ctx['lot2']->lot_number);
        $res->assertDontSee($ctx['expiredLot']->lot_number);
        $res->assertSee('Add Another Lot');
        $res->assertSee('Process Parameters');
        $res->assertSee('Add Reading');
        $res->assertSee('Parameter Readings');
        $res->assertSee('Output Materials');
        $res->assertSee('Stage Remarks');
        $res->assertSee('Save Draft');
        $res->assertSee('Submit Stage');

        $lotsRes = $this->actingAs($this->admin)->getJson(route('production.execution.material-lots', [
            'batch' => $ctx['batch']->id,
            'material_id' => $ctx['ginger']->id,
        ]));
        $lotsRes->assertStatus(200)->assertJson(['success' => true]);
        $lotNumbers = collect($lotsRes->json('lots'))->pluck('lot_number')->all();
        $this->assertContains($ctx['lot1']->lot_number, $lotNumbers);
        $this->assertContains($ctx['lot2']->lot_number, $lotNumbers);
        $this->assertNotContains($ctx['expiredLot']->lot_number, $lotNumbers);
    }

    public function test_save_draft_persists_without_deducting_and_prevents_duplicates(): void
    {
        $ctx = $this->createGingerScenario();
        $seq1 = $ctx['seq1'];
        $ginger = $ctx['ginger'];
        $lot1 = $ctx['lot1'];

        $payload = [
            'supervisor_remarks' => 'Draft allocation saved',
            'material_allocations' => [
                $ginger->id => [
                    [
                        'material_id' => $ginger->id,
                        'stock_lot_id' => $lot1->id,
                        'allocate_qty' => 20,
                        'uom_id' => $ctx['uomKg']->id,
                    ],
                ],
            ],
        ];

        $res1 = $this->actingAs($this->admin)->postJson(
            route('production.execution.save-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            $payload
        );
        $res1->assertStatus(200)->assertJson(['success' => true, 'saved' => true]);

        // Inventory must NOT be deducted on Save Draft
        $lot1->refresh();
        $this->assertEquals(100.0, (float) $lot1->available_qty);
        $this->assertEquals(0, StockLedger::where('stock_lot_id', $lot1->id)->where('transaction_type', 'Material Consumption')->count());

        $draftRows = BatchMaterialConsumption::where('batch_id', $ctx['batch']->id)
            ->where('batch_stage_execution_id', $seq1->id)
            ->get();
        $this->assertCount(1, $draftRows);
        $this->assertEquals('Draft', $draftRows->first()->status);
        $this->assertEquals(20.0, (float) $draftRows->first()->actual_consumed_qty);

        // Save Draft again with existing row id -> updates same row, no duplicates
        $payload['material_allocations'][$ginger->id][0]['id'] = $draftRows->first()->id;
        $payload['material_allocations'][$ginger->id][0]['allocate_qty'] = 25;

        $res2 = $this->actingAs($this->admin)->postJson(
            route('production.execution.save-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            $payload
        );
        $res2->assertStatus(200)->assertJson(['success' => true]);

        $draftRowsAfter = BatchMaterialConsumption::where('batch_id', $ctx['batch']->id)
            ->where('batch_stage_execution_id', $seq1->id)
            ->get();
        $this->assertCount(1, $draftRowsAfter);
        $this->assertEquals(25.0, (float) $draftRowsAfter->first()->actual_consumed_qty);
        $this->assertEquals(100.0, (float) $lot1->fresh()->available_qty);
    }

    public function test_submit_stage_deducts_inventory_records_ledger_updates_screens_and_is_idempotent(): void
    {
        $ctx = $this->createGingerScenario(true, true);
        $seq1 = $ctx['seq1'];
        $seq2 = $ctx['seq2'];
        $ginger = $ctx['ginger'];
        $lot1 = $ctx['lot1'];
        $reading = BatchParameterReading::where('batch_stage_execution_id', $seq1->id)->firstOrFail();

        $res = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'supervisor_remarks' => 'Stage 1 completed with GIN-001',
                'parameters' => [
                    ['id' => $reading->id, 'actual_value' => '6.8'],
                ],
                'material_allocations' => [
                    $ginger->id => [
                        [
                            'material_id' => $ginger->id,
                            'stock_lot_id' => $lot1->id,
                            'allocate_qty' => 20,
                            'uom_id' => $ctx['uomKg']->id,
                        ],
                    ],
                ],
                'stage_outputs' => [
                    [
                        'output_type' => 'WIP',
                        'material_id' => $ginger->id,
                        'output_name' => 'Ginger',
                        'actual_qty' => 19.5,
                        'uom_id' => $ctx['uomKg']->id,
                    ],
                ],
            ]
        );

        $res->assertStatus(200)->assertJson(['success' => true, 'completed' => true]);

        // 100 - 20 = 80 kg
        $lot1->refresh();
        $this->assertEquals(80.0, (float) $lot1->available_qty);
        $this->assertEquals(20.0, (float) $lot1->consumed_qty);

        // StockLedger transaction recorded
        $ledger = StockLedger::where('stock_lot_id', $lot1->id)
            ->where('transaction_type', 'Material Consumption')
            ->get();
        $this->assertCount(1, $ledger);
        $this->assertEquals(20.0, (float) $ledger->first()->outward_qty);
        // Warehouse balance across lot1 (80) + lot2 (60) + expiredLot (40) = 180
        $this->assertEquals(180.0, (float) $ledger->first()->balance_qty);
        $this->assertEquals($ctx['batch']->batch_number, $ledger->first()->reference_no);

        // BatchMaterialConsumption marked Consumed with ledger FK
        $cons = BatchMaterialConsumption::where('batch_id', $ctx['batch']->id)
            ->where('batch_stage_execution_id', $seq1->id)
            ->firstOrFail();
        $this->assertEquals('Consumed', $cons->status);
        $this->assertEquals($ledger->first()->id, $cons->stock_ledger_id);

        // Stage 1 Completed, Stage 2 Unlocked
        $seq1->refresh();
        $seq2->refresh();
        $this->assertEquals('Completed', $seq1->status);
        $this->assertNotNull($seq1->inventory_deducted_at);
        $this->assertEquals('In Progress', $seq2->status);

        // Output saved
        $this->assertDatabaseHas('batch_stage_outputs', [
            'batch_stage_execution_id' => $seq1->id,
            'output_name' => 'Ginger',
            'actual_qty' => 19.5,
        ]);

        // Stock pages reflect updated 80 kg balance and ledger entry
        $this->actingAs($this->admin)->get(route('inventory.stock.index', ['search' => $lot1->lot_number]))
            ->assertStatus(200)
            ->assertSee('80');
        $this->actingAs($this->admin)->get(route('inventory.stock.lots', ['search' => $lot1->lot_number]))
            ->assertStatus(200)
            ->assertSee('80');
        $this->actingAs($this->admin)->get(route('inventory.stock.ledger', ['search' => $ctx['batch']->batch_number]))
            ->assertStatus(200)
            ->assertSee($ctx['batch']->batch_number)
            ->assertSee($lot1->lot_number)
            ->assertSee('20');
        $this->actingAs($this->admin)->get(route('production.batches.show', $ctx['batch']))
            ->assertStatus(200)
            ->assertSee($lot1->lot_number)
            ->assertSee('Consumed');

        // Idempotency: re-submitting the same stage NEVER deducts inventory twice
        $retryRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'material_allocations' => [
                    $ginger->id => [
                        [
                            'material_id' => $ginger->id,
                            'stock_lot_id' => $lot1->id,
                            'allocate_qty' => 20,
                            'uom_id' => $ctx['uomKg']->id,
                        ],
                    ],
                ],
            ]
        );
        $retryRes->assertStatus(409);
        $this->assertEquals(80.0, (float) $lot1->fresh()->available_qty);
        $this->assertCount(1, StockLedger::where('stock_lot_id', $lot1->id)->where('transaction_type', 'Material Consumption')->get());
    }

    public function test_multiple_lots_allocation_deducts_each_lot_separately(): void
    {
        $ctx = $this->createGingerScenario();
        $seq1 = $ctx['seq1'];
        $ginger = $ctx['ginger'];
        $lot1 = $ctx['lot1'];
        $lot2 = $ctx['lot2'];

        $res = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'material_allocations' => [
                    $ginger->id => [
                        [
                            'material_id' => $ginger->id,
                            'stock_lot_id' => $lot1->id,
                            'allocate_qty' => 20,
                            'uom_id' => $ctx['uomKg']->id,
                        ],
                        [
                            'material_id' => $ginger->id,
                            'stock_lot_id' => $lot2->id,
                            'allocate_qty' => 30,
                            'uom_id' => $ctx['uomKg']->id,
                        ],
                    ],
                ],
            ]
        );

        $res->assertStatus(200)->assertJson(['success' => true, 'completed' => true]);

        $this->assertEquals(80.0, (float) $lot1->fresh()->available_qty);
        $this->assertEquals(30.0, (float) $lot2->fresh()->available_qty);

        $consumptions = BatchMaterialConsumption::where('batch_id', $ctx['batch']->id)
            ->where('batch_stage_execution_id', $seq1->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $consumptions);
        $this->assertEquals(50.0, (float) $consumptions->sum('actual_consumed_qty'));
        $this->assertEquals(1, StockLedger::where('stock_lot_id', $lot1->id)->where('transaction_type', 'Material Consumption')->count());
        $this->assertEquals(1, StockLedger::where('stock_lot_id', $lot2->id)->where('transaction_type', 'Material Consumption')->count());
    }

    public function test_inventory_validation_blocks_over_allocation_negative_zero_expired_and_unmet_stage(): void
    {
        $ctx = $this->createGingerScenario(true);
        $seq1 = $ctx['seq1'];
        $ginger = $ctx['ginger'];
        $lot1 = $ctx['lot1'];
        $expiredLot = $ctx['expiredLot'];
        $reading = BatchParameterReading::where('batch_stage_execution_id', $seq1->id)->firstOrFail();

        // 1. Over-allocation (120 kg when 100 kg available)
        $overRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'parameters' => [['id' => $reading->id, 'actual_value' => '7.0']],
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => 120, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $overRes->assertStatus(422)
            ->assertJsonFragment(['message' => 'Insufficient stock. Available quantity: 100 kg.']);
        $this->assertEquals(100.0, (float) $lot1->fresh()->available_qty);

        // 2. Two rows on same lot totaling > available (60 + 60 = 120 > 100)
        $dupOverRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'parameters' => [['id' => $reading->id, 'actual_value' => '7.0']],
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => 60, 'uom_id' => $ctx['uomKg']->id],
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => 60, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $dupOverRes->assertStatus(422)
            ->assertJsonFragment(['message' => 'Insufficient stock. Available quantity: 100 kg.']);

        // 3. Negative quantity
        $negRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.save-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => -5, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $negRes->assertStatus(422);

        // 4. Zero quantity on selected lot when submitting
        $zeroRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'parameters' => [['id' => $reading->id, 'actual_value' => '7.0']],
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => 0, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $zeroRes->assertStatus(422);

        // 5. Expired lot blocked
        $expRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'parameters' => [['id' => $reading->id, 'actual_value' => '7.0']],
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $expiredLot->id, 'allocate_qty' => 10, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $expRes->assertStatus(422);
        $this->assertEquals(40.0, (float) $expiredLot->fresh()->available_qty);

        // 6. Missing mandatory parameter -> stage stays In Progress and inventory is NOT deducted!
        $unmetParamRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.complete-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'material_allocations' => [
                    $ginger->id => [
                        ['material_id' => $ginger->id, 'stock_lot_id' => $lot1->id, 'allocate_qty' => 20, 'uom_id' => $ctx['uomKg']->id],
                    ],
                ],
            ]
        );
        $unmetParamRes->assertStatus(422)->assertJson(['completed' => false, 'saved' => true]);
        $this->assertEquals(100.0, (float) $lot1->fresh()->available_qty);
        $this->assertEquals('In Progress', $seq1->fresh()->status);
    }

    public function test_add_reading_logs_parameter_reading_history(): void
    {
        $ctx = $this->createGingerScenario(true);
        $seq1 = $ctx['seq1'];
        $reading = BatchParameterReading::where('batch_stage_execution_id', $seq1->id)->firstOrFail();

        $res = $this->actingAs($this->admin)->postJson(
            route('production.execution.save-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'log_reading' => 1,
                'parameters' => [
                    ['id' => $reading->id, 'actual_value' => '6.5'],
                ],
            ]
        );

        $res->assertStatus(200)->assertJson(['success' => true]);
        $reading->refresh();
        $this->assertEquals('6.5', $reading->actual_value);
        $this->assertIsArray($reading->reading_history);
        $this->assertCount(1, $reading->reading_history);
        $this->assertEquals('6.5', $reading->reading_history[0]['value']);
    }

    public function test_expected_process_condition_parameter_auto_syncs_into_section_c(): void
    {
        $ctx = $this->createGingerScenario();
        $seq1 = $ctx['seq1'];
        $holdingParam = Parameter::firstOrCreate(
            ['code' => 'PRM-HLD-TEST'],
            ['name' => 'Holding Time', 'parameter_type' => 'Numeric', 'status' => 'Active']
        );

        $recipeStage = $seq1->recipeStage;
        $recipeStage->expected_process_conditions = [
            [
                'parameter_id' => $holdingParam->id,
                'parameter_name' => 'Holding Time',
                'operator' => '>',
                'value' => '30',
                'hold_time_minutes' => 30,
            ],
        ];
        $recipeStage->save();

        // Opening the execution page auto-creates the Section C parameter input for Holding Time
        $pageRes = $this->actingAs($this->admin)->get(route('production.execution.show', $ctx['batch']));
        $pageRes->assertStatus(200);
        $pageRes->assertSee('Holding Time');

        $reading = BatchParameterReading::where('batch_stage_execution_id', $seq1->id)
            ->where('parameter_name', 'Holding Time')
            ->firstOrFail();

        // Saving Holding Time = 92 (> 30) and actual_hold_time_minutes = 92 satisfies the process condition
        $saveRes = $this->actingAs($this->admin)->postJson(
            route('production.execution.save-stage', ['batch' => $ctx['batch']->id, 'stageExecution' => $seq1->id]),
            [
                'actual_hold_time_minutes' => 92,
                'parameters' => [
                    ['id' => $reading->id, 'actual_value' => '92'],
                ],
            ]
        );
        $saveRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString('Process condition Holding Time &gt; 30 (hold 30 min, actual 92 min) (actual: 92): met', $saveRes->json('checklist_html'));
    }
}
