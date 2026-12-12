<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Plant;
use App\Models\QcTest;
use App\Models\StateMaster;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\Parameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MasterBugFixesRegressionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    }

    public function test_customer_create_and_edit_persist_payment_terms_days_without_500(): void
    {
        $state = StateMaster::active()->first();

        $createRes = $this->actingAs($this->admin)->post(route('masters.customers.store'), [
            'customer_code'      => 'CUST-REG-01',
            'name'               => 'Regression Buyer Co',
            'mobile'             => '9876543210',
            'state_id'           => $state?->id,
            'payment_terms_days' => 30,
            'status'             => 'Active',
        ]);
        $createRes->assertRedirect(route('masters.customers.index'));

        $customer = Customer::where('code', 'CUST-REG-01')->firstOrFail();
        $this->assertSame(30, $customer->payment_terms_days);

        $editRes = $this->actingAs($this->admin)->put(route('masters.customers.update', $customer), [
            'name'               => 'Regression Buyer Updated',
            'mobile'             => '9876543211',
            'state_id'           => $state?->id,
            'payment_terms_days' => 45,
            'status'             => 'Active',
        ]);
        $editRes->assertRedirect(route('masters.customers.index'));

        $customer->refresh();
        $this->assertSame(45, $customer->payment_terms_days);

        $showRes = $this->actingAs($this->admin)->get(route('masters.customers.show', $customer));
        $showRes->assertStatus(200)->assertSee('45 Days');

        $delRes = $this->actingAs($this->admin)->delete(route('masters.customers.destroy', $customer));
        $delRes->assertRedirect(route('masters.customers.index'));
        $this->assertSoftDeleted('customers', ['id' => $customer->id]);
    }

    public function test_unused_material_with_warehouses_can_be_deleted(): void
    {
        $category = MaterialCategory::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $warehouse = Warehouse::where('status', 'Active')->firstOrFail();

        $createRes = $this->actingAs($this->admin)->post(route('masters.materials.store'), [
            'save_action'             => 'finalize',
            'material_code'           => 'MAT-REG-DEL-01',
            'name'                    => 'Deletable Material With WH',
            'category_id'             => $category->id,
            'base_uom_id'             => $uom->id,
            'material_type'           => 'Powder',
            'gst_applicable'          => '1',
            'gst_rate'                => '18',
            'cess_applicable'         => '0',
            'shelf_life_applicable'   => '0',
            'initial_stock_available' => '0',
            'has_warehouse_ids'       => '1',
            'warehouse_ids'           => [$warehouse->id],
        ]);
        $createRes->assertRedirect(route('masters.materials.index'));

        $material = Material::where('material_code', 'MAT-REG-DEL-01')->firstOrFail();
        $this->assertCount(1, $material->warehouses);

        $delRes = $this->actingAs($this->admin)->deleteJson(route('masters.materials.destroy', $material));
        $delRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertSoftDeleted('materials', ['id' => $material->id]);
    }

    public function test_company_show_displays_drug_license_no(): void
    {
        $state = StateMaster::active()->first();

        $createRes = $this->actingAs($this->admin)->post(route('masters.companies.store'), [
            'company_code'    => 'CMPREG01',
            'company_name'    => 'Regression Company Pvt Ltd',
            'state_id'        => $state?->id,
            'drug_license_no' => 'AYU-REG-7788',
            'status'          => 'Active',
        ]);
        $createRes->assertRedirect(route('masters.companies.index'));

        $company = CompanySetting::where('company_code', 'CMPREG01')->firstOrFail();
        $showRes = $this->actingAs($this->admin)->get(route('masters.companies.show', $company));
        $showRes->assertStatus(200)->assertSee('AYU-REG-7788');
    }

    public function test_plant_autogenerates_blank_code_and_persists_contact_and_email(): void
    {
        $createRes = $this->actingAs($this->admin)->post(route('masters.plants.store'), [
            'code'    => '',
            'name'    => 'Auto Code Plant Test',
            'contact' => '9876543210',
            'email'   => 'plant.reg@example.com',
            'status'  => 'Active',
        ]);
        $createRes->assertRedirect(route('masters.plants.index'));

        $plant = Plant::where('name', 'Auto Code Plant Test')->firstOrFail();
        $this->assertStringStartsWith('PLT-', $plant->code);
        $this->assertSame('9876543210', $plant->contact);
        $this->assertSame('plant.reg@example.com', $plant->email);

        $editPage = $this->actingAs($this->admin)->get(route('masters.plants.edit', $plant));
        $editPage->assertStatus(200)->assertSee('name="contact"', false)->assertSee('name="email"', false);

        $updateRes = $this->actingAs($this->admin)->put(route('masters.plants.update', $plant), [
            'name'    => 'Auto Code Plant Updated',
            'contact' => '9123456780',
            'email'   => 'plant.upd@example.com',
            'status'  => 'Active',
        ]);
        $updateRes->assertRedirect(route('masters.plants.index'));

        $plant->refresh();
        $this->assertSame('9123456780', $plant->contact);
        $this->assertSame('plant.upd@example.com', $plant->email);
    }

    public function test_department_persists_description_and_dead_modal_removed(): void
    {
        $indexRes = $this->actingAs($this->admin)->get(route('masters.departments.index'));
        $indexRes->assertStatus(200)
            ->assertSee('name="description"', false)
            ->assertDontSee('id="editDeptModal"', false);

        $createRes = $this->actingAs($this->admin)->post(route('masters.departments.store'), [
            'code'        => 'DEPT-REG01',
            'name'        => 'Regression Dept',
            'description' => 'Initial dept description',
            'status'      => 'Active',
        ]);
        $createRes->assertRedirect(route('masters.departments.index'));

        $dept = Department::where('code', 'DEPT-REG01')->firstOrFail();
        $this->assertSame('Initial dept description', $dept->description);

        $editRes = $this->actingAs($this->admin)->put(route('masters.departments.update', $dept), [
            'code'        => 'DEPT-REG01',
            'name'        => 'Regression Dept',
            'description' => 'Updated dept description',
            'status'      => 'Active',
        ]);
        $editRes->assertRedirect(route('masters.departments.index'));
        $this->assertSame('Updated dept description', $dept->fresh()->description);
    }

    public function test_activity_modal_save_blank_code_and_duration_uom_default_work(): void
    {
        $indexRes = $this->actingAs($this->admin)->get(route('masters.activities.index'));
        $indexRes->assertStatus(200)->assertSee('name="duration_uom"', false);

        // Blank code + omitted duration_uom should default cleanly to ACT-XX and Minutes
        $res1 = $this->actingAs($this->admin)->post(route('masters.activities.store'), [
            'name'        => 'Auto Code Activity Default',
            'code'        => '',
            'description' => 'Default duration UOM test',
            'status'      => 'Active',
        ]);
        $res1->assertRedirect(route('masters.activities.index'));

        $act = Activity::where('name', 'Auto Code Activity Default')->firstOrFail();
        $this->assertStringStartsWith('ACT-', $act->code);
        $this->assertSame('Minutes', $act->duration_uom);

        // Modal submit with explicit default_duration + Hours
        $res2 = $this->actingAs($this->admin)->post(route('masters.activities.store'), [
            'name'             => 'Modal Activity With Hours',
            'code'             => '',
            'default_duration' => 3,
            'duration_uom'     => 'Hours',
            'status'           => 'Active',
        ]);
        $res2->assertRedirect(route('masters.activities.index'));

        $act2 = Activity::where('name', 'Modal Activity With Hours')->firstOrFail();
        $this->assertStringStartsWith('ACT-', $act2->code);
        $this->assertNotSame($act->code, $act2->code);
        $this->assertSame(3, $act2->default_duration);
        $this->assertSame('Hours', $act2->duration_uom);
    }

    public function test_parameter_blank_code_and_limits_target_mandatory_options_persist(): void
    {
        $res = $this->actingAs($this->admin)->post(route('masters.parameters.store'), [
            'name'           => 'Regression Parameter',
            'code'           => '',
            'parameter_type' => 'Numeric',
            'uom'            => 'KG',
            'min_value'      => '10.5',
            'max_value'      => '95.25',
            'target_value'   => '50',
            'options'        => 'Low, Medium, High',
            'is_mandatory'   => '1',
            'status'         => 'Active',
        ]);
        $res->assertRedirect(route('masters.parameters.index'));

        $param = Parameter::where('name', 'Regression Parameter')->firstOrFail();
        $this->assertStringStartsWith('PRM-', $param->code);
        $this->assertEquals(10.5, (float) $param->min_value);
        $this->assertEquals(95.25, (float) $param->max_value);
        $this->assertSame('50', $param->target_value);
        $this->assertTrue((bool) $param->is_mandatory);
        $this->assertSame(['Low', 'Medium', 'High'], $param->options);

        $updateRes = $this->actingAs($this->admin)->put(route('masters.parameters.update', $param), [
            'name'           => 'Regression Parameter Updated',
            'parameter_type' => 'Numeric',
            'uom'            => 'KG',
            'min_value'      => '15',
            'max_value'      => '85',
            'target_value'   => '55',
            'options'        => '',
            'is_mandatory'   => '0',
            'status'         => 'Active',
        ]);
        $updateRes->assertRedirect(route('masters.parameters.index'));

        $param->refresh();
        $this->assertEquals(15.0, (float) $param->min_value);
        $this->assertEquals(85.0, (float) $param->max_value);
        $this->assertSame('55', $param->target_value);
        $this->assertFalse((bool) $param->is_mandatory);
        $this->assertNull($param->options);
    }

    public function test_equipment_blank_code_capacity_uom_and_calibration_due_date_persist(): void
    {
        $res = $this->actingAs($this->admin)->post(route('masters.equipments.store'), [
            'name'                 => 'Regression Reactor',
            'code'                 => '',
            'equipment_type'       => 'Reactor',
            'capacity'             => '1200',
            'capacity_uom'         => 'Litres',
            'calibration_due_date' => '2027-06-30',
            'status'               => 'Active',
        ]);
        $res->assertRedirect(route('masters.equipments.index'));

        $eq = Equipment::where('name', 'Regression Reactor')->firstOrFail();
        $this->assertStringStartsWith('EQ-', $eq->code);
        $this->assertSame('Litres', $eq->capacity_uom);
        $this->assertSame('2027-06-30', optional($eq->next_calibration_date)->format('Y-m-d'));
        $this->assertSame('2027-06-30', optional($eq->calibration_due_date)->format('Y-m-d'));

        $showRes = $this->actingAs($this->admin)->get(route('masters.equipments.show', $eq));
        $showRes->assertStatus(200)->assertSee('1200.00 Litres')->assertSee('30-06-2027');

        $updateRes = $this->actingAs($this->admin)->put(route('masters.equipments.update', $eq), [
            'name'                 => 'Regression Reactor Updated',
            'category'             => 'Vessel',
            'equipment_status'     => 'Available',
            'capacity'             => '1500',
            'capacity_uom'         => 'KG',
            'calibration_due_date' => '2028-01-15',
            'status'               => 'Active',
        ]);
        $updateRes->assertRedirect(route('masters.equipments.index'));

        $eq->refresh();
        $this->assertSame('KG', $eq->capacity_uom);
        $this->assertNotNull($eq->capacity_uom_id);
        $this->assertSame('2028-01-15', optional($eq->next_calibration_date)->format('Y-m-d'));
    }

    public function test_qc_test_blank_code_standard_min_max_and_result_type_persist(): void
    {
        $res = $this->actingAs($this->admin)->post(route('masters.qc-tests.store'), [
            'name'         => 'Regression Assay',
            'code'         => '',
            'test_type'    => 'Chemical',
            'result_type'  => 'Numeric',
            'standard_min' => '1.25',
            'standard_max' => '5.75',
            'test_method'  => 'HPLC',
            'status'       => 'Active',
        ]);
        $res->assertRedirect(route('masters.qc-tests.index'));

        $qc = QcTest::where('test_name', 'Regression Assay')->firstOrFail();
        $this->assertStringStartsWith('QC-', $qc->test_code);
        $this->assertEquals(1.25, (float) $qc->standard_min);
        $this->assertEquals(5.75, (float) $qc->standard_max);

        $showRes = $this->actingAs($this->admin)->get(route('masters.qc-tests.show', $qc));
        $showRes->assertStatus(200)->assertSee('1.25 to 5.75');

        $updateRes = $this->actingAs($this->admin)->put(route('masters.qc-tests.update', $qc), [
            'test_name'     => 'Regression Assay Updated',
            'test_category' => 'Instrumental',
            'result_type'   => 'Numeric',
            'standard_min'  => '2.0',
            'standard_max'  => '6.5',
            'status'        => 'Active',
        ]);
        $updateRes->assertRedirect(route('masters.qc-tests.index'));

        $qc->refresh();
        $this->assertEquals(2.0, (float) $qc->standard_min);
        $this->assertEquals(6.5, (float) $qc->standard_max);
    }
}
