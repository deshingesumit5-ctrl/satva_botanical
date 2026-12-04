<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\StateMaster;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CompanyMasterSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_company_master_crud_multi_gst_and_settings_sync(): void
    {
        $resIndex = $this->actingAs($this->admin)->get(route('masters.companies.index'));
        $resIndex->assertStatus(200);

        $gj = StateMaster::where('gst_state_code', '24')->firstOrFail();
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();

        $resCreate = $this->actingAs($this->admin)->post(route('masters.companies.store'), [
            'company_code'          => 'COMP-SUB-' . substr(uniqid(), -3),
            'company_name'          => 'Sattva Extracts Division',
            'short_name'            => 'SED',
            'pan'                   => 'ABCDE1234F',
            'cin_no'                => 'U24230GJ2024PTC123456',
            'address'               => 'Plot 88, GIDC Vatva',
            'communication_address' => 'Suite 402, Trade Center',
            'city'                  => 'Ahmedabad',
            'state_id'              => $gj->id,
            'country'               => 'India',
            'pincode'               => '382445',
            'contact_person'        => 'Kiran Patel',
            'contact_number'        => '9876543210',
            'gst_registered'        => '1',
            'gst_registrations'     => [
                [
                    'gstin' => '24ABCDE1234F1Z5',
                    'state_id' => $gj->id,
                    'registration_address' => 'GIDC Vatva, Gujarat',
                    'status' => 'Active',
                    'is_default' => '1',
                ],
                [
                    'gstin' => '27ABCDE1234F2Z3',
                    'state_id' => $mh->id,
                    'registration_address' => 'Bhiwandi Depot, Maharashtra',
                    'status' => 'Active',
                    'is_default' => '0',
                ],
            ],
            'status' => 'Active',
        ]);
        $resCreate->assertRedirect(route('masters.companies.index'));

        $comp = CompanySetting::where('company_name', 'Sattva Extracts Division')->firstOrFail();
        $this->assertEquals('24ABCDE1234F1Z5', $comp->gstin);
        $this->assertEquals(2, $comp->gstRegistrations()->count());

        $this->actingAs($this->admin)->get(route('masters.companies.show', $comp))->assertStatus(200);
        $this->actingAs($this->admin)->get(route('settings.company'))->assertStatus(200);
    }

    public function test_company_form_renders_company_name_code_status_asterisks_and_state_code_sync(): void
    {
        $company = CompanySetting::firstOrFail();

        foreach ([route('masters.companies.create'), route('masters.companies.edit', $company)] as $url) {
            $res = $this->actingAs($this->admin)->get($url);
            $res->assertStatus(200);
            $res->assertSee('name="company_code"', false);
            $res->assertSee('name="company_name"', false);
            $res->assertSee('name="short_name"', false);
            $res->assertSee('name="status" class="form-select', false);
            $res->assertSee('data-keep-select="1"', false);
            $res->assertSee('<label class="form-label required">Company Code</label>', false);
            $res->assertSee('<label class="form-label required">Company Name</label>', false);
            $res->assertSee('<label class="form-label required">Status</label>', false);
            $res->assertSee('id="companyMasterStateCode"', false);
            $res->assertSee('data-gst-code="27"', false);
            $res->assertSee('min-width: 82px', false);
            $res->assertSee('min-width: 120px', false);
            $res->assertSee('GSTIN <span class="text-danger">*</span>', false);
            $res->assertSee('GST Registration State <span class="text-danger">*</span>', false);
        }

        // Verify modal normalization guard, single-dot CSS, and compact GST input padding
        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString("path.startsWith('/masters/companies')", $appJs);
        $this->assertStringContainsString("!colWrapper.classList.contains('row')", $appJs);

        $formsCss = file_get_contents(public_path('css/forms.css'));
        $this->assertStringContainsString('.badge-active:not(:has(.badge-dot))::before', $formsCss);
        $this->assertStringContainsString('.badge-inactive:not(:has(.badge-dot))::before', $formsCss);
        $this->assertStringContainsString('.gst-registrations-card .gst-row-code', $formsCss);
    }

    public function test_ajax_modal_can_create_and_update_additional_company(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $code = 'COMP-AJAX-' . substr(uniqid(), -4);

        $createRes = $this->actingAs($this->admin)->postJson(route('masters.companies.store'), [
            'company_code'      => $code,
            'company_name'      => 'Sattva Herbal Exports LLP',
            'short_name'        => 'SHEL',
            'state_id'          => $mh->id,
            'city'              => 'Pune',
            'gst_registered'    => '1',
            'gst_registrations' => [
                [
                    'gstin'                => '27AABCS9999K1Z2',
                    'state_id'             => $mh->id,
                    'registration_address' => 'Chakan MIDC, Pune',
                    'status'               => 'Active',
                    'is_default'           => '1',
                ],
            ],
            'status' => 'Active',
        ]);
        $createRes->assertStatus(200)->assertJson(['success' => true]);

        $comp = CompanySetting::where('company_code', strtoupper($code))->firstOrFail();
        $this->assertEquals('Sattva Herbal Exports LLP', $comp->company_name);
        $this->assertEquals('27AABCS9999K1Z2', $comp->gstin);

        $updateRes = $this->actingAs($this->admin)->putJson(route('masters.companies.update', $comp), [
            'company_code'      => $code,
            'company_name'      => 'Sattva Herbal Exports Pvt Ltd',
            'short_name'        => 'SHEPL',
            'state_id'          => $mh->id,
            'city'              => 'Nashik',
            'gst_registered'    => '1',
            'gst_registrations' => [
                [
                    'gstin'                => '27AABCS9999K1Z2',
                    'state_id'             => $mh->id,
                    'registration_address' => 'Ambad MIDC, Nashik',
                    'status'               => 'Active',
                    'is_default'           => '1',
                ],
            ],
            'status' => 'Inactive',
        ]);
        $updateRes->assertStatus(200)->assertJson(['success' => true]);

        $comp->refresh();
        $this->assertEquals('Sattva Herbal Exports Pvt Ltd', $comp->company_name);
        $this->assertEquals('Nashik', $comp->city);
        $this->assertEquals('Inactive', $comp->status);
    }

    public function test_search_and_status_filters_work_properly_across_masters(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $gj = StateMaster::where('gst_state_code', '24')->firstOrFail();

        // 1. Company Master: search by code, name, short_name, city, state, GST code, secondary GSTIN, and status
        $comp = CompanySetting::create([
            'company_code'   => 'COMP-FLT-' . substr(uniqid(), -3),
            'company_name'   => 'Sahyadri Botanicals Filter Co',
            'short_name'     => 'SBFC',
            'state_id'       => $mh->id,
            'state'          => $mh->state_name,
            'city'           => 'Kolhapur',
            'gst_registered' => true,
            'gstin'          => '27AABCF1111A1Z5',
            'status'         => 'Inactive',
        ]);
        $comp->gstRegistrations()->create([
            'gstin'      => '24AABCF2222B1Z3',
            'state_id'   => $gj->id,
            'status'     => 'Active',
            'is_default' => false,
        ]);

        $this->actingAs($this->admin)->get(route('masters.companies.index', ['search' => '  Kolhapur  ']))
            ->assertStatus(200)->assertSee('Sahyadri Botanicals Filter Co');
        $this->actingAs($this->admin)->get(route('masters.companies.index', ['search' => 'Maharashtra']))
            ->assertStatus(200)->assertSee('Sahyadri Botanicals Filter Co');
        $this->actingAs($this->admin)->get(route('masters.companies.index', ['search' => '24AABCF2222B1Z3']))
            ->assertStatus(200)->assertSee('Sahyadri Botanicals Filter Co');
        $this->actingAs($this->admin)->get(route('masters.companies.index', ['status' => 'Inactive']))
            ->assertStatus(200)->assertSee('Sahyadri Botanicals Filter Co');
        $this->actingAs($this->admin)->get(route('masters.companies.index', ['status' => 'Active']))
            ->assertStatus(200)->assertDontSee('Sahyadri Botanicals Filter Co');

        // 2. Customer Master: search by city
        \App\Models\Customer::create([
            'code'   => 'CUST-FLT-' . substr(uniqid(), -4),
            'name'   => 'Nagpur Herbal Buyer',
            'city'   => 'Nagpur',
            'status' => 'Active',
        ]);
        $this->actingAs($this->admin)->get(route('masters.customers.index', ['search' => 'Nagpur']))
            ->assertStatus(200)->assertSee('Nagpur Herbal Buyer');

        // 3. Equipment Master: status=Maintenance finds Under Maintenance equipment
        \App\Models\Equipment::create([
            'code'             => 'EQ-MNT-' . substr(uniqid(), -4),
            'name'             => 'Maint Filter Extractor',
            'category'         => 'Extractor',
            'equipment_status' => 'Under Maintenance',
            'status'           => 'Active',
        ]);
        $this->actingAs($this->admin)->get(route('masters.equipments.index', ['status' => 'Maintenance']))
            ->assertStatus(200)->assertSee('Maint Filter Extractor');

        // 4. Supplier Master: status=Inactive does not return Draft suppliers
        \App\Models\Supplier::create([
            'code'            => 'SUP-DRF-' . substr(uniqid(), -4),
            'name'            => 'Draft Only Filter Supplier',
            'status'          => 'Inactive',
            'supplier_status' => 'Draft',
        ]);
        $this->actingAs($this->admin)->get(route('masters.suppliers.index', ['status' => 'Inactive']))
            ->assertStatus(200)->assertDontSee('Draft Only Filter Supplier');
        $this->actingAs($this->admin)->get(route('masters.suppliers.index', ['status' => 'Draft']))
            ->assertStatus(200)->assertSee('Draft Only Filter Supplier');

        // 5. Plant Master: search by address
        \App\Models\Plant::create([
            'code'    => 'PLT-FLT-' . substr(uniqid(), -4),
            'name'    => 'Aurangabad Extraction Unit',
            'address' => 'Waluj MIDC Sector 4',
            'status'  => 'Active',
        ]);
        $this->actingAs($this->admin)->get(route('masters.plants.index', ['search' => 'Waluj']))
            ->assertStatus(200)->assertSee('Aurangabad Extraction Unit');

        // 6. Material Master: Finalized, Draft, and Inactive filters
        $uom = \App\Models\Uom::firstOrFail();
        \App\Models\Material::create([
            'material_code'   => 'MAT-FIN-' . substr(uniqid(), -4),
            'name'            => 'Finalized Herb Filter Test',
            'material_type'   => 'Solid',
            'base_uom_id'     => $uom->id,
            'material_status' => 'Finalized',
            'status'          => 'Active',
        ]);
        $draftCode = 'MAT-DRF-' . substr(uniqid(), -4);
        \App\Models\Material::create([
            'material_code'   => $draftCode,
            'name'            => 'Draft Herb Filter Test',
            'material_type'   => 'Solid',
            'base_uom_id'     => $uom->id,
            'material_status' => 'Draft',
            'status'          => 'Inactive',
        ]);
        $this->actingAs($this->admin)->get(route('masters.materials.index', [
            'search'          => 'Finalized Herb Filter Test',
            'material_status' => 'Finalized',
        ]))->assertStatus(200)->assertSee('Finalized Herb Filter Test');
        $this->actingAs($this->admin)->get(route('masters.materials.index', [
            'search'          => 'Draft Herb Filter Test',
            'material_status' => 'Finalized',
        ]))->assertStatus(200)->assertDontSee($draftCode);

        // 7. Warehouse Master: search by state name and status
        \App\Models\Warehouse::create([
            'code'     => 'WH-FLT-' . substr(uniqid(), -4),
            'name'     => 'Pune Cold Storage WH',
            'type'     => 'Raw Material',
            'state_id' => $mh->id,
            'city'     => 'Pune',
            'status'   => 'Active',
        ]);
        $this->actingAs($this->admin)->get(route('masters.warehouses.index', [
            'search' => 'Maharashtra',
            'status' => 'Active',
        ]))->assertStatus(200)->assertSee('Pune Cold Storage WH');
    }
}
