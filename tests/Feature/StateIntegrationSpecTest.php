<?php

namespace Tests\Feature;

use App\Models\CompanyGstRegistration;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerGstRegistration;
use App\Models\Dispatch;
use App\Models\Material;
use App\Models\Plant;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StateMaster;
use App\Models\Supplier;
use App\Models\SupplierGstRegistration;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StateIntegrationSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@gmail.com')->firstOrFail();
    }

    public function test_dropdown_excludes_inactive_and_special_reference_unless_toggled(): void
    {
        $inactiveAp = StateMaster::where('gst_state_code', '28')->firstOrFail();
        $this->assertEquals('Inactive', $inactiveAp->status);

        $specialOther = StateMaster::where('gst_state_code', '97')->firstOrFail();
        $this->assertEquals('SPECIAL_REFERENCE', $specialOther->state_type);

        $regularIds = StateMaster::dropdownOptions(null, false)->pluck('id')->all();
        $this->assertNotContains($inactiveAp->id, $regularIds);
        $this->assertNotContains($specialOther->id, $regularIds);

        $withSpecialIds = StateMaster::dropdownOptions(null, true)->pluck('id')->all();
        $this->assertNotContains($inactiveAp->id, $withSpecialIds);
        $this->assertContains($specialOther->id, $withSpecialIds);

        // Historical inactive state remains visible on edit when passed as includeId
        $withHistoricalIds = StateMaster::dropdownOptions($inactiveAp->id, false)->pluck('id')->all();
        $this->assertContains($inactiveAp->id, $withHistoricalIds);
    }

    public function test_party_multi_gst_registrations_gstin_prefix_validation_and_independent_address_state(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $gj = StateMaster::where('gst_state_code', '24')->firstOrFail();
        $ka = StateMaster::where('gst_state_code', '29')->firstOrFail();
        $material = Material::where('status', 'Active')->firstOrFail();
        $prod = Product::where('status', 'Active')->firstOrFail();

        // 1. Mismatched GSTIN prefix (24...) vs chosen registration state (27 MH) must fail validation
        $badRes = $this->actingAs($this->admin)->post(route('masters.suppliers.store'), [
            'has_supplier_form' => 1,
            'name' => 'GST Prefix Mismatch Supplier ' . uniqid(),
            'contact_person' => 'Anil',
            'mobile' => '9876543211',
            'state_id' => $mh->id,
            'address' => 'Plot 9, Pune',
            'products' => ["material:{$material->id}"],
            'status' => 'Active',
            'gst_registered' => 1,
            'gst_registrations' => [
                [
                    'gstin' => '24AABCM1234A1Z5',
                    'state_id' => $mh->id, // mismatch: prefix 24 vs state code 27
                    'status' => 'Active',
                    'is_default' => 1,
                ],
            ],
        ]);
        $badRes->assertSessionHasErrors('gst_registrations.0.gstin');

        // 2. Supplier with Address State = Karnataka (29), but 2 independent GST registrations in Maharashtra (27) and Gujarat (24)
        $supName = 'Multi State Vendor ' . uniqid();
        $okRes = $this->actingAs($this->admin)->post(route('masters.suppliers.store'), [
            'has_supplier_form' => 1,
            'name' => $supName,
            'contact_person' => 'Meera',
            'mobile' => '9876543212',
            'state_id' => $ka->id,
            'address' => 'Bengaluru Office',
            'products' => ["material:{$material->id}"],
            'status' => 'Active',
            'gst_registered' => 1,
            'gst_registrations' => [
                [
                    'gstin' => '27aabcv1111a1z5',
                    'state_id' => $mh->id,
                    'registration_address' => 'Pune Depot',
                    'status' => 'Active',
                    'is_default' => 0,
                ],
                [
                    'gstin' => '24aabcv2222a1z6',
                    'state_id' => $gj->id,
                    'registration_address' => 'Ahmedabad Plant',
                    'status' => 'Active',
                    'is_default' => 1,
                ],
            ],
        ]);
        $okRes->assertRedirect(route('masters.suppliers.index'));

        $sup = Supplier::with(['stateMaster', 'gstRegistrations'])->where('name', $supName)->firstOrFail();
        $this->assertEquals($ka->id, $sup->state_id);
        $this->assertTrue($sup->gst_registered);
        $this->assertEquals('24AABCV2222A1Z6', $sup->gstin); // uppercased default
        $this->assertCount(2, $sup->gstRegistrations);

        // Customer multi-row registrations & independent address state
        $custCode = 'CUST-SPEC-' . uniqid();
        $custRes = $this->actingAs($this->admin)->post(route('masters.customers.store'), [
            'customer_code' => $custCode,
            'name' => 'Multi State Customer ' . uniqid(),
            'mobile' => '9876543210',
            'state_id' => $ka->id, // Address state = 29 KA
            'status' => 'Active',
            'gst_registered' => 1,
            'gst_registrations' => [
                ['gstin' => '27AABCC3333A1Z7', 'state_id' => $mh->id, 'status' => 'Active', 'is_default' => 1],
                ['gstin' => '24AABCC4444A1Z8', 'state_id' => $gj->id, 'status' => 'Active', 'is_default' => 0],
            ],
        ]);
        $custRes->assertRedirect(route('masters.customers.index'));
        $cust = Customer::where('code', $custCode)->firstOrFail();
        $this->assertEquals($ka->id, $cust->state_id);
        $this->assertEquals('27AABCC3333A1Z7', $cust->gstin);
        $this->assertCount(2, $cust->gstRegistrations);

        // Company Settings address state (KA 29) + multi-state GST registrations (MH 27 + GJ 24)
        $coRes = $this->actingAs($this->admin)->put(route('settings.company.update'), [
            'company_name' => 'Sattva Botanical Manufacturing Pvt. Ltd.',
            'state_id' => $ka->id,
            'gst_registered' => 1,
            'gst_registrations' => [
                ['gstin' => '27AAAAA0000A1Z5', 'state_id' => $mh->id, 'status' => 'Active', 'is_default' => 0],
                ['gstin' => '24AAAAA0000A1Z6', 'state_id' => $gj->id, 'status' => 'Active', 'is_default' => 1],
            ],
        ]);
        $coRes->assertRedirect();
        $co = CompanySetting::with('gstRegistrations')->find(1);
        $this->assertEquals($ka->id, $co->state_id);
        $this->assertEquals('24AAAAA0000A1Z6', $co->gstin);
        $this->assertCount(2, $co->gstRegistrations);
    }

    public function test_po_purchase_invoice_so_sales_invoice_gst_determination_and_snapshot_immutability(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $gj = StateMaster::where('gst_state_code', '24')->firstOrFail();
        $ka = StateMaster::where('gst_state_code', '29')->firstOrFail();

        $company = CompanySetting::firstOrCreate(['id' => 1]);
        $companyRegMh = CompanyGstRegistration::firstOrCreate(
            ['company_setting_id' => $company->id, 'gstin' => '27AAAAA0000A1Z5'],
            ['state_id' => $mh->id, 'status' => 'Active', 'is_default' => true]
        );

        $material = Material::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->where('is_stock_unit', true)->firstOrFail();

        // Supplier with Address in KA (29), NO active GST reg initially
        $unregSupplier = Supplier::create([
            'code' => 'SUP-NOREG-' . uniqid(),
            'name' => 'Unregistered Supplier ' . uniqid(),
            'state_id' => $ka->id,
            'gst_registered' => false,
            'status' => 'Active',
        ]);

        // Creating PO with unregistered supplier is blocked cleanly (no 500)
        $blockedPoRes = $this->actingAs($this->admin)->post(route('purchase.orders.store'), [
            'supplier_id' => $unregSupplier->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'items' => [
                ['material_id' => $material->id, 'quantity' => 10, 'uom_id' => $uom->id, 'unit_price' => 100, 'tax_percent' => 18],
            ],
        ]);
        $blockedPoRes->assertSessionHas('error');
        $this->assertNull(PurchaseOrder::where('supplier_id', $unregSupplier->id)->first());

        // Supplier with Address in KA (29), but GST Registrations in MH (27) and GJ (24)
        $sup = Supplier::create([
            'code' => 'SUP-TAX-' . uniqid(),
            'name' => 'Tax Test Supplier ' . uniqid(),
            'state_id' => $ka->id,
            'gst_registered' => true,
            'gstin' => '27AABCT1111A1Z1',
            'status' => 'Active',
        ]);
        $supRegMh = SupplierGstRegistration::create([
            'supplier_id' => $sup->id, 'gstin' => '27AABCT1111A1Z1', 'state_id' => $mh->id, 'status' => 'Active', 'is_default' => true,
        ]);
        $supRegGj = SupplierGstRegistration::create([
            'supplier_id' => $sup->id, 'gstin' => '24AABCT2222A1Z2', 'state_id' => $gj->id, 'status' => 'Active', 'is_default' => false,
        ]);

        // PO 1: Company 27 vs Supplier Reg 27 (ignoring KA Address State!) -> CGST + SGST (90 + 90)
        $this->actingAs($this->admin)->post(route('purchase.orders.store'), [
            'supplier_id' => $sup->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $supRegMh->id,
            'items' => [
                ['material_id' => $material->id, 'quantity' => 10, 'uom_id' => $uom->id, 'unit_price' => 100, 'tax_percent' => 18],
            ],
        ])->assertRedirect();

        $poIntra = PurchaseOrder::where('supplier_id', $sup->id)->latest('id')->firstOrFail();
        $this->assertEquals('CGST_SGST', $poIntra->tax_type);
        $this->assertEquals(90.00, (float) $poIntra->cgst_amount);
        $this->assertEquals(90.00, (float) $poIntra->sgst_amount);
        $this->assertEquals(0.00, (float) $poIntra->igst_amount);
        $this->assertEquals('27AABCT1111A1Z1', $poIntra->tax_snapshot['party_gstin']);
        $this->assertEquals('27', $poIntra->tax_snapshot['party_state_code']);

        // PO 2: Company 27 vs Supplier Reg 24 (Gujarat) -> IGST (180)
        $this->actingAs($this->admin)->post(route('purchase.orders.store'), [
            'supplier_id' => $sup->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $supRegGj->id,
            'items' => [
                ['material_id' => $material->id, 'quantity' => 10, 'uom_id' => $uom->id, 'unit_price' => 100, 'tax_percent' => 18],
            ],
        ])->assertRedirect();

        $poInter = PurchaseOrder::where('supplier_id', $sup->id)->latest('id')->firstOrFail();
        $this->assertEquals('IGST', $poInter->tax_type);
        $this->assertEquals(0.00, (float) $poInter->cgst_amount);
        $this->assertEquals(0.00, (float) $poInter->sgst_amount);
        $this->assertEquals(180.00, (float) $poInter->igst_amount);
        $this->assertEquals('24AABCT2222A1Z2', $poInter->tax_snapshot['party_gstin']);
        $this->assertEquals('24', $poInter->tax_snapshot['party_state_code']);

        // Purchase Invoice using Gujarat reg -> IGST 180
        $piInvNo = 'PI-SPEC-' . uniqid();
        $this->actingAs($this->admin)->post(route('sales.purchase-invoices.store'), [
            'supplier_id' => $sup->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $supRegGj->id,
            'supplier_invoice_number' => $piInvNo,
            'invoice_date' => now()->toDateString(),
            'taxable_amount' => 1000,
            'other_charges' => 0,
            'total_amount' => 1180,
        ])->assertRedirect(route('sales.purchase-invoices.index'));

        $pi = PurchaseInvoice::where('supplier_invoice_number', $piInvNo)->firstOrFail();
        $this->assertEquals('IGST', $pi->tax_type);
        $this->assertEquals(180.00, (float) $pi->igst_amount);
        $this->assertEquals(0.00, (float) $pi->cgst_amount);

        // Sales Order & Sales Invoice: Customer address in KA (29), Registration in GJ (24)
        $prod = Product::where('status', 'Active')->where('is_saleable', true)->firstOrFail();
        $cust = Customer::create([
            'code' => 'CUST-TAX-' . uniqid(),
            'name' => 'Tax Customer ' . uniqid(),
            'state_id' => $ka->id,
            'gst_registered' => true,
            'gstin' => '24AABCT9999A1Z3',
            'status' => 'Active',
        ]);
        $custRegGj = CustomerGstRegistration::create([
            'customer_id' => $cust->id, 'gstin' => '24AABCT9999A1Z3', 'state_id' => $gj->id, 'status' => 'Active', 'is_default' => true,
        ]);

        // SO defaulting POS from Customer Reg (24 GJ) vs Company (27 MH) => IGST
        $this->actingAs($this->admin)->post(route('sales.orders.store'), [
            'customer_id' => $cust->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $custRegGj->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $prod->id, 'quantity' => 5, 'uom_id' => $uom->id, 'unit_price' => 200, 'tax_percent' => 18],
            ],
        ])->assertRedirect();

        $soInter = SalesOrder::where('customer_id', $cust->id)->latest('id')->firstOrFail();
        $this->assertEquals('IGST', $soInter->tax_type);
        $this->assertEquals($gj->id, $soInter->place_of_supply_state_id);
        $this->assertEquals(180.00, (float) $soInter->igst_amount);
        $this->assertEquals('24', $soInter->tax_snapshot['place_of_supply_code']);

        // SO overriding Place of Supply to MH (27) despite GJ customer GSTIN => CGST + SGST (90 + 90)
        $this->actingAs($this->admin)->post(route('sales.orders.store'), [
            'customer_id' => $cust->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $custRegGj->id,
            'place_of_supply_state_id' => $mh->id,
            'order_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $prod->id, 'quantity' => 5, 'uom_id' => $uom->id, 'unit_price' => 200, 'tax_percent' => 18],
            ],
        ])->assertRedirect();

        $soPosOverride = SalesOrder::where('customer_id', $cust->id)->latest('id')->firstOrFail();
        $this->assertEquals('CGST_SGST', $soPosOverride->tax_type);
        $this->assertEquals($mh->id, $soPosOverride->place_of_supply_state_id);
        $this->assertEquals(90.00, (float) $soPosOverride->cgst_amount);
        $this->assertEquals(90.00, (float) $soPosOverride->sgst_amount);

        // Sales Invoice against Dispatch inherits & snapshots
        $dispatch = Dispatch::create([
            'dispatch_number' => 'DSP-SPEC-' . uniqid(),
            'sales_order_id' => $soInter->id,
            'customer_id' => $cust->id,
            'dispatch_date' => now()->toDateString(),
            'status' => 'Dispatched',
            'created_by' => $this->admin->id,
        ]);
        $this->actingAs($this->admin)->post(route('sales.invoices.store'), [
            'customer_id' => $cust->id,
            'dispatch_id' => $dispatch->id,
            'sales_order_id' => $soInter->id,
            'company_gst_registration_id' => $companyRegMh->id,
            'party_gst_registration_id' => $custRegGj->id,
            'place_of_supply_state_id' => $gj->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $prod->id, 'quantity' => 5, 'uom_id' => $uom->id, 'unit_price' => 200, 'tax_percent' => 18],
            ],
        ])->assertRedirect();

        $sinv = SalesInvoice::where('dispatch_id', $dispatch->id)->firstOrFail();
        $this->assertEquals('IGST', $sinv->tax_type);
        $this->assertEquals(180.00, (float) $sinv->igst_amount);

        // Snapshot Immutability: even if StateMaster or Party GSTIN is edited later, posted snapshot remains intact
        $gj->update(['state_name' => 'Gujarat Updated Name']);
        $supRegGj->update(['gstin' => '24ZZZZZ9999Z1Z9']);
        $custRegGj->update(['gstin' => '24YYYYY8888Y1Z9']);

        $poInter->refresh();
        $sinv->refresh();
        $this->assertEquals('24AABCT2222A1Z2', $poInter->tax_snapshot['party_gstin']);
        $this->assertEquals('Gujarat', $poInter->tax_snapshot['party_state_name']);
        $this->assertEquals('24AABCT9999A1Z3', $sinv->tax_snapshot['party_gstin']);
        $this->assertEquals('Gujarat', $sinv->tax_snapshot['place_of_supply_state_name']);
    }
}
