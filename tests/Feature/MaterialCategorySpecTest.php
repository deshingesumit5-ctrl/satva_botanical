<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchMaterialConsumption;
use App\Models\BatchStageExecution;
use App\Models\Department;
use App\Models\Grn;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Recipe;
use App\Models\RecipeMaterial;
use App\Models\RecipeStage;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\Stage;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\EligibilityService;
use App\Services\ForeignKeyUsageService;
use App\Services\PermissionService;
use Database\Seeders\MaterialCategorySeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MaterialCategorySpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionService::ensurePermissionsExist();
        $this->admin = User::whereHas('role', fn($q) => $q->where('role_code', 'super_admin'))->first()
            ?? User::firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_seeder_populates_12_categories_idempotently_and_maps_existing_materials(): void
    {
        $countBefore = MaterialCategory::count();
        (new MaterialCategorySeeder())->run();
        $this->assertEquals($countBefore, MaterialCategory::count());

        $expected = ['RM', 'CHEM', 'SOL', 'WATER', 'CONS', 'PACK', 'WIP', 'REC', 'BYP', 'SPENT', 'WASTE', 'FG'];
        foreach ($expected as $code) {
            $this->assertTrue(MaterialCategory::where('code', $code)->exists(), "Missing category {$code}");
        }

        // Verify all existing materials have category_id mapped
        $this->assertEquals(0, Material::whereNull('category_id')->count());
    }

    public function test_material_category_crud_hierarchy_path_cycle_guard_and_delete_protection(): void
    {
        $chem = MaterialCategory::where('code', 'CHEM')->firstOrFail();
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();

        $indexRes = $this->get(route('masters.material-categories.index'));
        $indexRes->assertStatus(200)->assertSee('Chemicals');

        // Create child category
        $createRes = $this->post(route('masters.material-categories.store'), [
            'name'                              => '  Acids  ',
            'code'                              => '  CHEM-ACID  ',
            'parent_id'                         => $chem->id,
            'default_uom_id'                    => $kg->id,
            'description'                       => 'Inorganic and organic acids',
            'purchase_applicable'               => '1',
            'production_consumption_applicable' => '1',
            'production_output_applicable'      => '0',
            'inventory_applicable'              => '1',
            'sales_applicable'                  => '0',
            'qc_applicable'                     => '1',
            'status'                            => 'Active',
        ]);
        $createRes->assertRedirect(route('masters.material-categories.index'));

        $acids = MaterialCategory::where('code', 'CHEM-ACID')->firstOrFail();
        $this->assertEquals('Chemicals > Acids', $acids->full_path);

        // Case-insensitive duplicate check
        $dupRes = $this->postJson(route('masters.material-categories.store'), [
            'name'                              => 'acids',
            'code'                              => 'chem-acid',
            'purchase_applicable'               => 1,
            'production_consumption_applicable' => 1,
            'production_output_applicable'      => 0,
            'inventory_applicable'              => 1,
            'sales_applicable'                  => 0,
            'qc_applicable'                     => 1,
            'status'                            => 'Active',
        ]);
        $dupRes->assertStatus(422)->assertJsonValidationErrors(['name', 'code']);

        // Self-parent and circular chain guard: try making $chem a child of $acids
        $cycleRes = $this->putJson(route('masters.material-categories.update', $chem), [
            'name'                              => $chem->name,
            'code'                              => $chem->code,
            'parent_id'                         => $acids->id,
            'purchase_applicable'               => 1,
            'production_consumption_applicable' => 1,
            'production_output_applicable'      => 0,
            'inventory_applicable'              => 1,
            'sales_applicable'                  => 0,
            'qc_applicable'                     => 1,
            'status'                            => 'Active',
        ]);
        $cycleRes->assertStatus(422)->assertJsonValidationErrors(['parent_id']);

        // Parent cannot be deleted while child or materials exist
        $this->assertTrue(app(ForeignKeyUsageService::class)->isInUse('material_categories', $chem->id));
        $blockDel = $this->deleteJson(route('masters.material-categories.destroy', $chem));
        $blockDel->assertStatus(422);

        // Unused child can be soft-deleted
        $delChild = $this->deleteJson(route('masters.material-categories.destroy', $acids));
        $delChild->assertStatus(200);
        $this->assertSoftDeleted('material_categories', ['id' => $acids->id]);
    }

    public function test_used_category_code_change_requires_override_permission_and_reason(): void
    {
        $rm = MaterialCategory::where('code', 'RM')->firstOrFail();
        $this->assertTrue($rm->materials()->exists());

        // Non-override role blocked from changing code
        $limitedRole = Role::create([
            'role_name' => 'Limited Cat Editor',
            'role_code' => 'limited_cat_' . uniqid(),
            'status'    => 'Active',
        ]);
        $editPermIds = Permission::whereIn('code', [
            'masters.material_categories.view',
            'masters.material_categories.edit',
        ])->pluck('id')->all();
        $limitedRole->permissions()->sync($editPermIds);

        $limitedUser = User::create([
            'user_id'  => 'EMP-' . uniqid(),
            'name'     => 'Limited User',
            'email'    => 'lim_' . uniqid() . '@sattvabotanical.local',
            'username' => 'lim_' . uniqid(),
            'password' => bcrypt('Secret@123'),
            'role_id'  => $limitedRole->id,
            'status'   => 'Active',
        ]);

        $this->actingAs($limitedUser)->putJson(route('masters.material-categories.update', $rm), [
            'name'                              => $rm->name,
            'code'                              => 'RM-NEW',
            'purchase_applicable'               => 1,
            'production_consumption_applicable' => 1,
            'production_output_applicable'      => 0,
            'inventory_applicable'              => 1,
            'sales_applicable'                  => 1,
            'qc_applicable'                     => 1,
            'status'                            => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['code']);

        // Super admin with override fails without reason, succeeds with reason
        $this->actingAs($this->admin)->putJson(route('masters.material-categories.update', $rm), [
            'name'                              => $rm->name,
            'code'                              => 'RM-OVR',
            'purchase_applicable'               => 1,
            'production_consumption_applicable' => 1,
            'production_output_applicable'      => 0,
            'inventory_applicable'              => 1,
            'sales_applicable'                  => 1,
            'qc_applicable'                     => 1,
            'status'                            => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['override_reason']);

        $this->actingAs($this->admin)->putJson(route('masters.material-categories.update', $rm), [
            'name'                              => $rm->name,
            'code'                              => 'RM-OVR',
            'override_reason'                   => 'Audit correction approved by QA head',
            'purchase_applicable'               => 1,
            'production_consumption_applicable' => 1,
            'production_output_applicable'      => 0,
            'inventory_applicable'              => 1,
            'sales_applicable'                  => 1,
            'qc_applicable'                     => 1,
            'status'                            => 'Active',
        ])->assertStatus(200);

        $this->assertEquals('RM-OVR', $rm->fresh()->code);
    }

    public function test_eligibility_service_enforcement_and_non_inventory_material_flow(): void
    {
        $kg = Uom::where('uom_code', 'KG')->firstOrFail();

        // Create custom category with Purchase=No, Consumption=Yes, Output=No, Inventory=No, Sales=No, QC=No
        $utilCat = MaterialCategory::create([
            'name'                              => 'Direct Utility Test',
            'code'                              => 'DUT-TEST-' . uniqid(),
            'purchase_applicable'               => false,
            'production_consumption_applicable' => true,
            'production_output_applicable'      => false,
            'inventory_applicable'              => false,
            'sales_applicable'                  => false,
            'qc_applicable'                     => false,
            'status'                            => 'Active',
        ]);

        // Material created with qc_required=1 gets forced to false because category qc_applicable=false
        $this->post(route('masters.materials.store'), [
            'material_code' => 'NON-INV-' . uniqid(),
            'name'          => 'Filtered Steam Utility',
            'category_id'   => $utilCat->id,
            'material_type' => 'Gas',
            'base_uom_id'   => $kg->id,
            'qc_required'   => '1',
            'status'        => 'Active',
        ])->assertRedirect(route('masters.materials.index'));

        $steamMat = Material::where('name', 'Filtered Steam Utility')->firstOrFail();
        $eligibility = app(EligibilityService::class);
        $this->assertFalse($eligibility->canPurchase($steamMat));
        $this->assertTrue($eligibility->canConsume($steamMat));
        $this->assertFalse($eligibility->canOutput($steamMat));
        $this->assertFalse($eligibility->isInventoryItem($steamMat));
        $this->assertFalse($eligibility->qcApplicable($steamMat));
        $this->assertFalse((bool) $steamMat->qc_required);

        // PR blocks non-purchasable material on NEW selection
        $dept = Department::firstOrFail();
        $prFail = $this->postJson(route('purchase.requisitions.store'), [
            'department_id'    => $dept->id,
            'required_by_date' => now()->addDays(5)->toDateString(),
            'items'            => [
                ['material_id' => $steamMat->id, 'quantity' => '10', 'uom_id' => $kg->id],
            ],
        ]);
        $prFail->assertStatus(422);
        $this->assertStringContainsString('Filtered Steam Utility', json_encode($prFail->json()));

        // GRN for non-inventory material does NOT create StockLot or StockLedger
        $catPurchNonInv = MaterialCategory::create([
            'name'                              => 'Non-Inv Purchased Service',
            'code'                              => 'NIP-' . uniqid(),
            'purchase_applicable'               => true,
            'production_consumption_applicable' => true,
            'production_output_applicable'      => false,
            'inventory_applicable'              => false,
            'sales_applicable'                  => false,
            'qc_applicable'                     => false,
            'status'                            => 'Active',
        ]);
        $nonInvMat = Material::create([
            'material_code'     => 'NIM-' . uniqid(),
            'name'              => 'Direct Pipeline Water',
            'material_category' => 'Water',
            'category_id'       => $catPurchNonInv->id,
            'material_type'     => 'Liquid',
            'base_uom_id'       => $kg->id,
            'lot_tracking'      => false,
            'qc_required'       => false,
            'status'            => 'Active',
        ]);

        $sup = \App\Models\Supplier::firstOrFail();
        $wh = Warehouse::firstOrFail();
        $lotsBefore = StockLot::where('material_id', $nonInvMat->id)->count();
        $ledgersBefore = StockLedger::where('material_id', $nonInvMat->id)->count();

        $this->post(route('purchase.grn.store'), [
            'supplier_id'  => $sup->id,
            'warehouse_id' => $wh->id,
            'items'        => [
                ['material_id' => $nonInvMat->id, 'received_quantity' => '150', 'uom_id' => $kg->id],
            ],
        ])->assertRedirect();

        $this->assertEquals($lotsBefore, StockLot::where('material_id', $nonInvMat->id)->count());
        $this->assertEquals($ledgersBefore, StockLedger::where('material_id', $nonInvMat->id)->count());

        // Material Report with category filter & subtotals returns 200
        $rep = $this->get(route('reports.material', ['category_id' => $utilCat->id]));
        $rep->assertStatus(200)->assertSee('Stock Subtotals by Category');
    }
}
