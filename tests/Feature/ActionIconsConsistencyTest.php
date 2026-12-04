<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\MonthlyExpense;
use App\Models\Parameter;
use App\Models\Plant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\QcTest;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\BulkLocationGenerationService;
use App\Services\LocationStructureService;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ActionIconsConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_location_structure_shows_view_edit_delete_sequence_and_handles_edit_and_delete_safely(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-ACT-' . substr(uniqid(), -4),
            'name' => 'Action Test WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);
        $rack = LocationType::where('code', 'RACK')->firstOrFail();

        $svc = app(LocationStructureService::class);
        $draft = $svc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Draft Layout',
            'levels' => [[
                'location_type_id' => $rack->id,
                'parent_location_type_id' => null,
                'hierarchy_sequence' => 1,
                'number_of_children' => 2,
                'location_code_prefix' => 'R',
                'number_of_digits' => 2,
            ]],
        ], null, $this->admin);
        $active = $svc->activate($draft, $this->admin);

        // Index renders View (eye), Edit (pencil), Delete (trash) in exact sequence in one line even for Active structure
        $indexHtml = $this->get(route('masters.location-structures.index'))->assertOk()->getContent();
        $rowStart = strpos($indexHtml, $active->configuration_code);
        $this->assertNotFalse($rowStart);
        $rowSlice = substr($indexHtml, $rowStart, 1800);

        $eyePos = strpos($rowSlice, 'bi-eye');
        $pencilPos = strpos($rowSlice, 'bi-pencil');
        $trashPos = strpos($rowSlice, 'bi-trash');
        $this->assertNotFalse($eyePos);
        $this->assertNotFalse($pencilPos);
        $this->assertNotFalse($trashPos);
        $this->assertStringContainsString('d-inline-flex', $rowSlice);
        $this->assertLessThan($pencilPos, $eyePos);
        $this->assertLessThan($trashPos, $pencilPos);

        // Ungenerated Active structure can be opened in Edit form and updated
        $this->get(route('masters.location-structures.edit', $active))
            ->assertOk()
            ->assertSee('Save Changes')
            ->assertDontSee('Hierarchy levels are locked');

        $this->putJson(route('masters.location-structures.update', $active), [
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Updated Active Layout',
            'save_action' => 'update',
            'levels' => [[
                'location_type_id' => $rack->id,
                'parent_location_type_id' => '',
                'hierarchy_sequence' => 1,
                'number_of_children' => 3,
                'location_code_prefix' => 'R',
                'numbering_format' => 'NUMERIC_PADDED',
                'starting_number' => 1,
                'number_of_digits' => 2,
                'separator' => '-',
                'allow_inventory_storage' => 1,
            ]],
        ])->assertOk()->assertJson(['success' => true]);

        $active->refresh();
        $this->assertSame('Updated Active Layout', $active->configuration_name);
        $this->assertSame(3, (int) $active->expected_location_count);

        // Generate locations -> now levels are locked and delete is safely blocked
        $bulkSvc = app(BulkLocationGenerationService::class);
        $log = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $active->id,
            'generation_type' => 'Initial',
        ], $this->admin);
        $bulkSvc->startGeneration($log);

        $this->get(route('masters.location-structures.edit', $active))
            ->assertOk()
            ->assertSee('Hierarchy levels are locked');

        $this->putJson(route('masters.location-structures.update', $active), [
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Metadata Only Update',
            'remarks' => 'Safe metadata edit',
            'save_action' => 'update',
        ])->assertOk()->assertJson(['success' => true]);
        $this->assertSame('Metadata Only Update', $active->fresh()->configuration_name);

        $this->deleteJson(route('masters.location-structures.destroy', $active))
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertNotNull(WarehouseLocationStructure::find($active->id));

        // New ungenerated version can be deleted cleanly
        $v2 = $svc->createNewVersion($active, $this->admin);
        $this->deleteJson(route('masters.location-structures.destroy', $v2))
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNull(WarehouseLocationStructure::find($v2->id));
    }

    public function test_bulk_location_actions_sequence_and_delete_protection(): void
    {
        $wh = Warehouse::create([
            'code' => 'WH-BLKACT-' . substr(uniqid(), -4),
            'name' => 'Bulk Action WH',
            'type' => 'Raw Material',
            'detailed_location_tracking' => true,
            'status' => 'Active',
        ]);
        $rack = LocationType::where('code', 'RACK')->firstOrFail();

        $svc = app(LocationStructureService::class);
        $struct = $svc->activate($svc->saveDraft([
            'warehouse_id' => $wh->id,
            'configuration_name' => 'Bulk Layout',
            'levels' => [[
                'location_type_id' => $rack->id,
                'parent_location_type_id' => null,
                'hierarchy_sequence' => 1,
                'number_of_children' => 2,
                'location_code_prefix' => 'R',
                'number_of_digits' => 2,
            ]],
        ], null, $this->admin), $this->admin);

        $bulkSvc = app(BulkLocationGenerationService::class);
        $preview = $bulkSvc->createPreview([
            'warehouse_id' => $wh->id,
            'structure_id' => $struct->id,
            'generation_type' => 'Initial',
        ], $this->admin);

        $html = $this->get(route('masters.bulk-locations.index'))->assertOk()->getContent();
        $pos = strpos($html, $preview->generation_code);
        $this->assertNotFalse($pos);
        $slice = substr($html, $pos, 1800);
        $this->assertLessThan(strpos($slice, 'bi-pencil'), strpos($slice, 'bi-eye'));
        $this->assertLessThan(strpos($slice, 'bi-trash'), strpos($slice, 'bi-pencil'));

        $this->deleteJson(route('masters.bulk-locations.destroy', $preview))
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNull(LocationGenerationLog::find($preview->id));
    }

    public function test_masters_and_admin_show_routes_and_view_edit_delete_action_sequence(): void
    {
        $plant = Plant::create(['code' => 'PLT-VW-' . uniqid(), 'name' => 'View Plant', 'status' => 'Active']);
        $dept = Department::create(['code' => 'DPT-VW-' . uniqid(), 'name' => 'View Dept', 'status' => 'Active']);
        $cat = ProductCategory::create(['code' => 'CAT-VW-' . uniqid(), 'name' => 'View Cat', 'display_order' => 1, 'status' => 'Active']);
        $act = Activity::create(['code' => 'ACT-VW-' . uniqid(), 'name' => 'View Act', 'duration_uom' => 'Minutes', 'status' => 'Active']);
        $param = Parameter::create(['code' => 'PRM-VW-' . uniqid(), 'name' => 'View Param', 'parameter_type' => 'Numeric', 'status' => 'Active']);
        $eq = Equipment::create(['code' => 'EQ-VW-' . uniqid(), 'name' => 'View Eq', 'category' => 'Reactor', 'status' => 'Active']);
        $qcTest = QcTest::create(['test_code' => 'QCT-VW-' . uniqid(), 'test_name' => 'View QC Test', 'result_type' => 'Numeric', 'status' => 'Active']);
        $role = Role::create(['role_code' => 'role_vw_' . uniqid(), 'role_name' => 'View Role ' . uniqid(), 'status' => 'Active']);

        $cases = [
            ['route' => 'masters.plants', 'model' => $plant, 'marker' => $plant->code],
            ['route' => 'masters.departments', 'model' => $dept, 'marker' => $dept->code],
            ['route' => 'masters.categories', 'model' => $cat, 'marker' => $cat->name],
            ['route' => 'masters.activities', 'model' => $act, 'marker' => $act->code],
            ['route' => 'masters.parameters', 'model' => $param, 'marker' => $param->code],
            ['route' => 'masters.equipments', 'model' => $eq, 'marker' => $eq->code],
            ['route' => 'masters.qc-tests', 'model' => $qcTest, 'marker' => $qcTest->test_code],
            ['route' => 'admin.roles', 'model' => $role, 'marker' => $role->role_code],
            ['route' => 'admin.users', 'model' => $this->admin, 'marker' => $this->admin->username],
        ];

        foreach ($cases as $c) {
            $this->get(route($c['route'] . '.show', $c['model']))->assertOk();

            $html = $this->get(route($c['route'] . '.index', ['search' => $c['marker']]))->assertOk()->getContent();
            $tbodyStart = strpos($html, '<tbody') ?: 0;
            $pos = strpos($html, $c['marker'], $tbodyStart);
            $this->assertNotFalse($pos, "Marker {$c['marker']} missing on {$c['route']}.index");
            $slice = substr($html, $pos, 2500);
            $eye = strpos($slice, 'bi-eye');
            $pencil = strpos($slice, 'bi-pencil');
            $this->assertNotFalse($eye, "Missing bi-eye on {$c['route']}.index");
            $this->assertNotFalse($pencil, "Missing bi-pencil on {$c['route']}.index");
            $this->assertLessThan($pencil, $eye, "Expected View before Edit on {$c['route']}.index");
            if ($c['model']->id !== $this->admin->id) {
                $trash = strpos($slice, 'bi-trash');
                $this->assertNotFalse($trash, "Missing bi-trash on {$c['route']}.index");
                $this->assertLessThan($trash, $pencil, "Expected Edit before Delete on {$c['route']}.index");
            }
        }
    }

    public function test_module_tables_render_view_before_edit_and_delete_in_one_line(): void
    {
        $uom = Uom::firstOrFail();
        $plant = Plant::firstOrFail();
        $wh = Warehouse::firstOrFail();
        $sup = Supplier::firstOrFail();
        $cust = Customer::firstOrFail();
        $prod = Product::firstOrFail();
        $recipe = Recipe::first() ?? Recipe::create([
            'recipe_code' => 'RCP-ACT-' . uniqid(),
            'name' => 'Action Test Recipe',
            'product_id' => $prod->id,
            'status' => 'Active',
        ]);
        $recipeVer = $recipe->currentVersion ?? RecipeVersion::where('recipe_id', $recipe->id)->first() ?? RecipeVersion::create([
            'recipe_id' => $recipe->id,
            'version_number' => 'V1.0',
            'reference_batch_size' => 100,
            'batch_uom_id' => $uom->id,
            'effective_from' => now()->toDateString(),
            'status' => 'Active',
        ]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-ACT-' . uniqid(),
            'supplier_id' => $sup->id,
            'po_date' => now()->toDateString(),
            'status' => 'Draft',
            'total_amount' => 100,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-ACT-' . uniqid(),
            'product_id' => $prod->id,
            'recipe_id' => $recipe->id,
            'recipe_version_id' => $recipeVer->id,
            'plant_id' => $plant->id,
            'warehouse_id' => $wh->id,
            'planned_qty' => 10,
            'uom_id' => $uom->id,
            'planned_start_date' => now()->toDateString(),
            'required_completion_date' => now()->addDay()->toDateString(),
            'status' => 'Draft',
            'created_by' => $this->admin->id,
        ]);

        $so = SalesOrder::create([
            'so_number' => 'SO-ACT-' . uniqid(),
            'customer_id' => $cust->id,
            'order_date' => now()->toDateString(),
            'status' => 'Draft',
            'total_amount' => 150,
            'created_by' => $this->admin->id,
        ]);

        $exp = MonthlyExpense::create([
            'expense_number' => 'EXP-ACT-' . uniqid(),
            'month' => 12,
            'year' => 2026,
            'entry_date' => now()->toDateString(),
            'expense_category' => 'Labour',
            'plant_id' => $plant->id,
            'amount' => 500,
            'status' => 'Draft',
            'entered_by' => $this->admin->id,
        ]);

        $poHtml = $this->get(route('purchase.orders.index'))->assertOk()->getContent();
        $poPos = strpos($poHtml, $po->po_number, strpos($poHtml, '<tbody') ?: 0);
        $this->assertNotFalse($poPos);
        $poSlice = substr($poHtml, $poPos, 2000);
        $this->assertLessThan(strpos($poSlice, 'bi-pencil'), strpos($poSlice, 'bi-eye'));
        $this->assertLessThan(strpos($poSlice, 'bi-trash'), strpos($poSlice, 'bi-pencil'));

        $planHtml = $this->get(route('production.plans.index'))->assertOk()->getContent();
        $planPos = strpos($planHtml, $plan->plan_number, strpos($planHtml, '<tbody') ?: 0);
        $this->assertNotFalse($planPos);
        $planSlice = substr($planHtml, $planPos, 2000);
        $this->assertLessThan(strpos($planSlice, 'bi-pencil'), strpos($planSlice, 'bi-eye'));
        $this->assertLessThan(strpos($planSlice, 'bi-trash'), strpos($planSlice, 'bi-pencil'));

        $soHtml = $this->get(route('sales.orders.index'))->assertOk()->getContent();
        $soPos = strpos($soHtml, $so->so_number, strpos($soHtml, '<tbody') ?: 0);
        $this->assertNotFalse($soPos);
        $soSlice = substr($soHtml, $soPos, 2000);
        $this->assertLessThan(strpos($soSlice, 'bi-pencil'), strpos($soSlice, 'bi-eye'));
        $this->assertLessThan(strpos($soSlice, 'bi-trash'), strpos($soSlice, 'bi-pencil'));

        $expHtml = $this->get(route('costing.expenses.index'))->assertOk()->getContent();
        $expPos = strpos($expHtml, $exp->expense_number, strpos($expHtml, '<tbody') ?: 0);
        $this->assertNotFalse($expPos);
        $expSlice = substr($expHtml, $expPos, 2000);
        $this->assertLessThan(strpos($expSlice, 'bi-check-circle'), strpos($expSlice, 'bi-eye'));

        $this->get(route('masters.states.index'))->assertOk()->assertDontSee('btn-action-delete');
    }
}
