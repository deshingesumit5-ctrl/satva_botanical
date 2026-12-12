<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LocationType;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Stage;
use App\Models\StateMaster;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MastersEightUpdatesSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_1_product_master_uses_rack_dropdown_from_storage_locations_and_preserves_legacy_on_edit(): void
    {
        $wh = Warehouse::where('status', 'Active')->firstOrFail();
        $rackType = LocationType::where('code', 'RACK')->firstOrFail();
        $rackCode = 'RACK-TST-' . uniqid();
        StorageLocation::create([
            'warehouse_id' => $wh->id,
            'location_type_id' => $rackType->id,
            'location_code' => $rackCode,
            'name' => 'Test Master Rack 01',
            'rack_no' => 'R01',
            'is_inventory_storage' => false,
            'status' => 'Active',
        ]);

        $createHtml = $this->get(route('masters.products.create'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('<select name="rack_number"', $createHtml);
        $this->assertStringContainsString($rackCode, $createHtml);

        $cat = ProductCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();

        // Blank rack_number submitted from dropdown fails validation
        $this->post(route('masters.products.store'), [
            'name' => 'No Rack Product ' . uniqid(),
            'product_type' => 'Finished Goods',
            'product_category_id' => $cat->id,
            'base_uom_id' => $uom->id,
            'purchase_price' => 100,
            'selling_price' => 150,
            'gst_rate' => 18,
            'rack_number' => '',
            'min_stock' => 5,
            'status' => 'Active',
        ])->assertSessionHasErrors('rack_number');

        // Selecting master rack persists cleanly
        $prodName = 'Master Rack Product ' . uniqid();
        $this->post(route('masters.products.store'), [
            'name' => $prodName,
            'product_type' => 'Finished Goods',
            'product_category_id' => $cat->id,
            'base_uom_id' => $uom->id,
            'purchase_price' => 100,
            'selling_price' => 150,
            'gst_rate' => 18,
            'rack_number' => $rackCode,
            'min_stock' => 5,
            'status' => 'Active',
        ])->assertRedirect(route('masters.products.index'));

        $product = Product::where('name', $prodName)->firstOrFail();
        $this->assertSame($rackCode, $product->rack_number);

        // Legacy custom rack_number stays visible on edit
        $legacyProduct = Product::create([
            'product_code' => 'PRD-LEG-' . uniqid(),
            'name' => 'Legacy Rack Product ' . uniqid(),
            'product_category_id' => $cat->id,
            'product_type' => 'Finished Goods',
            'base_uom_id' => $uom->id,
            'purchase_price' => 10,
            'selling_price' => 20,
            'gst_rate' => 5,
            'rack_number' => 'LEGACY-R99',
            'min_stock' => 0,
            'status' => 'Active',
        ]);
        $editHtml = $this->get(route('masters.products.edit', $legacyProduct))->assertStatus(200)->getContent();
        $this->assertStringContainsString('LEGACY-R99', $editHtml);
    }

    public function test_2_material_master_removes_gst_effective_from_create_edit_and_show(): void
    {
        $createRes = $this->get(route('masters.materials.create'))->assertStatus(200);
        $createRes->assertDontSee('GST Effective From');
        $createRes->assertDontSee('name="gst_effective_from"', false);

        $cat = MaterialCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $matName = 'No GST Eff Date Mat ' . uniqid();

        $this->post(route('masters.materials.store'), [
            'save_action' => 'finalize',
            'name' => $matName,
            'category_id' => $cat->id,
            'material_type' => 'Solid',
            'base_uom_id' => $uom->id,
            'gst_applicable' => '1',
            'gst_rate' => '18',
            'cess_applicable' => '0',
            'shelf_life_applicable' => '0',
            'initial_stock_available' => '0',
        ])->assertRedirect(route('masters.materials.index'));

        $material = Material::where('name', $matName)->firstOrFail();
        $this->get(route('masters.materials.edit', $material))
            ->assertStatus(200)
            ->assertDontSee('GST Effective From')
            ->assertDontSee('name="gst_effective_from"', false);

        $this->get(route('masters.materials.show', $material))
            ->assertStatus(200)
            ->assertDontSee('GST Effective From');
    }

    public function test_3_and_4_supplier_contact_person_and_address_line_1_are_optional_on_create_and_edit(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $material = Material::where('status', 'Active')->firstOrFail();
        $supName = 'Optional Fields Supplier ' . uniqid();

        $createHtml = $this->get(route('masters.suppliers.create'))->assertStatus(200)->getContent();
        $this->assertDoesNotMatchRegularExpression('/<label[^>]*class="[^"]*required[^"]*"[^>]*>\s*Primary Contact Person/', $createHtml);
        $this->assertDoesNotMatchRegularExpression('/<label[^>]*class="[^"]*required[^"]*"[^>]*>\s*Address Line 1/', $createHtml);

        $this->post(route('masters.suppliers.store'), [
            'has_supplier_form' => '1',
            'name' => $supName,
            'mobile' => '9876543210',
            'state_id' => $mh->id,
            'registered_address' => [
                'address_line_1' => '',
                'city' => 'Pune',
            ],
            'communication_address' => [
                'same_as_registered' => '1',
            ],
            'products' => ["material:{$material->id}"],
            'supplier_status' => 'Active',
        ])->assertRedirect(route('masters.suppliers.index'));

        $supplier = Supplier::with('addresses')->where('name', $supName)->firstOrFail();
        $this->assertNull($supplier->contact_person);
        $this->assertNull($supplier->address);
        $regAddr = $supplier->addresses->firstWhere('address_type', 'Registered');
        $this->assertNotNull($regAddr);
        $this->assertNull($regAddr->address_line_1);

        $this->put(route('masters.suppliers.update', $supplier), [
            'has_supplier_form' => '1',
            'name' => $supName . ' Updated',
            'mobile' => '9876543210',
            'state_id' => $mh->id,
            'registered_address' => [
                'address_line_1' => '',
                'city' => 'Mumbai',
            ],
            'products' => ["material:{$material->id}"],
            'supplier_status' => 'Active',
        ])->assertRedirect(route('masters.suppliers.index'));
    }

    public function test_5_6_7_customer_auto_code_mandatory_mobile_opening_balance_and_auto_state_code(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $ka = StateMaster::where('gst_state_code', '29')->firstOrFail();

        $createRes = $this->get(route('masters.customers.create'))->assertStatus(200);
        $createRes->assertSee('Opening Balance');
        $createRes->assertSee('State Code');
        $createRes->assertSee('data-code="27"', false);
        $createRes->assertSee('readonly', false);

        // Missing mobile fails validation
        $this->post(route('masters.customers.store'), [
            'name' => 'No Mobile Customer ' . uniqid(),
            'state_id' => $mh->id,
            'status' => 'Active',
        ])->assertSessionHasErrors('mobile');

        // Auto-generated customer_code when blank, plus opening_balance & derived state_code
        $custName = 'Auto Code Customer ' . uniqid();
        $this->post(route('masters.customers.store'), [
            'customer_code' => '',
            'name' => $custName,
            'mobile' => '9876501122',
            'opening_balance' => '12500.50',
            'state_id' => $mh->id,
            'status' => 'Active',
        ])->assertRedirect(route('masters.customers.index'));

        $cust = Customer::where('name', $custName)->firstOrFail();
        $this->assertMatchesRegularExpression('/^CUST-\d{4}$/', $cust->code);
        $this->assertSame('9876501122', $cust->mobile);
        $this->assertSame('12500.50', $cust->opening_balance);
        $this->assertSame('27', $cust->state_code);

        // Edit customer: mobile mandatory, state_code updates automatically from new state_id, opening_balance updates
        $this->put(route('masters.customers.update', $cust), [
            'name' => $custName,
            'mobile' => '',
            'state_id' => $ka->id,
            'status' => 'Active',
        ])->assertSessionHasErrors('mobile');

        $this->put(route('masters.customers.update', $cust), [
            'name' => $custName,
            'mobile' => '9876509988',
            'opening_balance' => '5400.75',
            'state_id' => $ka->id,
            'status' => 'Active',
        ])->assertRedirect(route('masters.customers.index'));

        $cust->refresh();
        $this->assertSame('9876509988', $cust->mobile);
        $this->assertSame('5400.75', $cust->opening_balance);
        $this->assertSame('29', $cust->state_code);

        $this->get(route('masters.customers.show', $cust))
            ->assertStatus(200)
            ->assertSee('5,400.75')
            ->assertSee('29');
    }

    public function test_8_add_stage_modal_stage_name_is_blank_even_when_stages_exist(): void
    {
        $stageName = 'Solvent Recovery & Concentration';
        Stage::firstOrCreate(
            ['stage_code' => 'STG-CHK-999'],
            [
                'stage_name' => $stageName,
                'category' => 'Treatment',
                'duration_uom' => 'Hours',
                'status' => 'Active',
            ]
        );

        $html = $this->get(route('masters.stages.index'))->assertStatus(200)->getContent();

        // Extract #addStageModal markup and verify stage_name input has empty value
        $this->assertMatchesRegularExpression(
            '/<div[^>]*id="addStageModal"[\s\S]*<input[^>]*name="stage_name"[^>]*value=""/i',
            $html
        );
        // Ensure #addStageModal does not pre-select Treatment or carry the last stage's name in its form input
        $modalPos = strpos($html, 'id="addStageModal"');
        $this->assertNotFalse($modalPos);
        $modalHtml = substr($html, $modalPos);
        $this->assertStringNotContainsString('value="' . $stageName . '"', $modalHtml);
    }
}
