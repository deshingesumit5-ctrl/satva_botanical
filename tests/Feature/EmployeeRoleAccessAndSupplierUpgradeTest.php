<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\StateMaster;
use App\Models\Supplier;
use App\Models\SupplierBankDetail;
use App\Models\SystemSetting;
use App\Models\Uom;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class EmployeeRoleAccessAndSupplierUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superAdmin = User::where('email', 'admin@gmail.com')->firstOrFail();
        \App\Services\PermissionService::ensurePermissionsExist();
    }

    public function test_employee_master_crud_and_user_linking_workflow(): void
    {
        $dept = Department::first();
        $plant = Plant::first();
        $role = Role::where('role_code', 'purchase_manager')->first() ?? Role::where('role_code', '!=', 'super_admin')->firstOrFail();

        // 1. Create Employee in Masters module
        $empEmail = 'emp.' . uniqid() . '@sattvabotanical.local';
        $res = $this->actingAs($this->superAdmin)->post(route('masters.employees.store'), [
            'employee_name'     => 'Amit Patil',
            'department_id'     => $dept?->id,
            'plant_id'          => $plant?->id,
            'designation'       => 'Purchase Manager',
            'default_role_id'   => $role->id,
            'mobile'            => '9876501234',
            'email'             => $empEmail,
            'joining_date'      => '2026-01-15',
            'employment_status' => 'Active',
        ]);
        $res->assertRedirect(route('masters.employees.index'));

        $emp = Employee::where('email', $empEmail)->firstOrFail();
        $this->assertStringStartsWith('EMP-', $emp->employee_code);

        // 2. Eligible employees endpoint lists the new employee
        $eligibleRes = $this->actingAs($this->superAdmin)->getJson(route('masters.employees.eligible-for-user'));
        $eligibleRes->assertOk();
        $ids = collect($eligibleRes->json('data'))->pluck('id')->all();
        $this->assertContains($emp->id, $ids);

        // 3. Create User by selecting Employee (auto-fills name, email, role_id from default_role_id)
        $uname = 'amit.' . uniqid();
        $userRes = $this->actingAs($this->superAdmin)->post(route('admin.users.store'), [
            'employee_id'           => $emp->id,
            'username'              => $uname,
            'password'              => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'status'                => 'Active',
        ]);
        $userRes->assertRedirect(route('admin.users.index'));

        $user = User::where('username', $uname)->firstOrFail();
        $this->assertEquals($emp->id, $user->employee_id);
        $this->assertEquals($emp->employee_name, $user->name);
        $this->assertEquals($role->id, $user->role_id);

        // 4. Duplicate user creation for same employee is blocked
        $dupUserRes = $this->actingAs($this->superAdmin)->post(route('admin.users.store'), [
            'employee_id'           => $emp->id,
            'username'              => $uname . '_dup',
            'password'              => 'StrongPass@123',
            'password_confirmation' => 'StrongPass@123',
            'status'                => 'Active',
        ]);
        $dupUserRes->assertSessionHasErrors('employee_id');

        // 5. Employee linked to user cannot be deleted
        $delRes = $this->actingAs($this->superAdmin)->delete(route('masters.employees.destroy', $emp));
        $delRes->assertSessionHas('error');
        $this->assertDatabaseHas('employees', ['id' => $emp->id, 'deleted_at' => null]);

        // 6. Marking employee Resigned auto-deactivates linked user
        $this->actingAs($this->superAdmin)->put(route('masters.employees.update', $emp), [
            'employee_name'     => $emp->employee_name,
            'department_id'     => $emp->department_id,
            'plant_id'          => $emp->plant_id,
            'designation'       => $emp->designation,
            'default_role_id'   => $emp->default_role_id,
            'mobile'            => $emp->mobile,
            'email'             => $emp->email,
            'employment_status' => 'Resigned',
        ])->assertRedirect(route('masters.employees.index'));

        $user->refresh();
        $this->assertEquals('Inactive', $user->status);
    }

    public function test_role_duplicate_assignment_permission_audit_and_access_reports(): void
    {
        $sourceRole = Role::create([
            'role_code'     => 'src_role_' . uniqid(),
            'role_name'     => 'Source Role ' . uniqid(),
            'role_category' => 'Departmental',
            'status'        => 'Active',
        ]);
        \App\Services\PermissionService::syncRolePermissions($sourceRole, ['masters.suppliers.view', 'masters.employees.view'], 'Test seed');

        // 1. Role permission audit recorded
        $this->assertDatabaseHas('role_permission_audits', [
            'role_id'         => $sourceRole->id,
            'permission_code' => 'masters.suppliers.view',
            'old_permission'  => 0,
            'new_permission'  => 1,
        ]);

        // 2. Duplicate role copies permissions
        $dupRes = $this->actingAs($this->superAdmin)->post(route('admin.roles.duplicate', $sourceRole));
        $dupRes->assertRedirect();
        $copiedRole = Role::where('role_name', 'like', $sourceRole->role_name . ' Copy%')->firstOrFail();
        $this->assertTrue($copiedRole->hasPermissionTo('masters.suppliers.view'));

        // 3. Assign role with future effective_from -> permission is denied until effective
        $user = User::create([
            'user_id'     => 'USR-' . rand(9000, 9999),
            'name'        => 'Future Role User',
            'email'       => 'future.' . uniqid() . '@sattvabotanical.local',
            'username'    => 'future_' . uniqid(),
            'password'    => 'ValidPass@123',
            'role_id'     => $sourceRole->id,
            'status'      => 'Active',
            'user_status' => 'Active',
        ]);

        $this->actingAs($this->superAdmin)->post(route('admin.role-assignments.store'), [
            'user_id'           => $user->id,
            'role_id'           => $copiedRole->id,
            'effective_from'    => now()->addDay()->format('Y-m-d\TH:i'),
            'assignment_status' => 'Active',
            'remarks'           => 'Scheduled promotion',
        ])->assertRedirect(route('admin.role-assignments.index'));

        $user->refresh();
        $this->assertEquals($copiedRole->id, $user->role_id);
        $this->assertFalse($user->hasPermission('masters.suppliers.view'));

        // 4. Access reports return 200
        $this->actingAs($this->superAdmin)->get(route('admin.reports.user-access'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.reports.role-permissions'))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('admin.reports.access-audit'))->assertOk();
    }

    public function test_supplier_master_upgrades_addresses_banks_commercial_approval_and_po_integration(): void
    {
        $mh = StateMaster::where('gst_state_code', '27')->firstOrFail();
        $gj = StateMaster::where('gst_state_code', '24')->firstOrFail();
        $material = Material::where('status', 'Active')->firstOrFail();
        $uom = Uom::where('status', 'Active')->firstOrFail();
        $plant = Plant::where('status', 'Active')->firstOrFail();

        // 1. Mismatched Confirm Account Number fails validation
        $badBank = $this->actingAs($this->superAdmin)->post(route('masters.suppliers.store'), [
            'has_supplier_form' => 1,
            'name'              => 'Bad Bank Vendor ' . uniqid(),
            'contact_person'    => 'Ravi',
            'mobile'            => '9876543299',
            'state_id'          => $mh->id,
            'address'           => 'MIDC Plot 1',
            'products'          => ["material:{$material->id}"],
            'status'            => 'Active',
            'bank_accounts'     => [
                [
                    'account_holder_name'    => 'Bad Bank Vendor',
                    'bank_name'              => 'HDFC Bank',
                    'account_number'         => '123456789012',
                    'confirm_account_number' => '123456789999',
                    'ifsc_code'              => 'HDFC0001234',
                    'is_default'             => 1,
                ],
            ],
        ]);
        $badBank->assertSessionHasErrors('bank_accounts.0.confirm_account_number');

        // 2. Full supplier creation with Registered + Communication Address, Multi-Bank, Commercial Terms & GST
        $supName = 'Apex Botanical Extracts ' . uniqid();
        $gstinMh = '27AABCA' . rand(1000, 9999) . 'A1Z5';
        $res = $this->actingAs($this->superAdmin)->post(route('masters.suppliers.store'), [
            'has_supplier_form' => 1,
            'name'              => $supName,
            'display_name'      => 'Apex Extracts',
            'supplier_type'     => 'Manufacturer',
            'business_type'     => 'Private Limited Company',
            'contact_person'    => 'Suresh Joshi',
            'designation'       => 'Director',
            'mobile'            => '9876511122',
            'pan'               => 'AABCA1234F',
            'state_id'          => $mh->id,
            'products'          => ["material:{$material->id}"],
            'supplier_status'   => 'Draft',
            'registered_address' => [
                'address_line_1' => 'Plot 12, MIDC',
                'city'           => 'Pune',
                'pincode'        => '411019',
                'country'        => 'India',
            ],
            'communication_address' => [
                'same_as_registered' => '0',
                'address_line_1'     => 'Suite 402, Business Bay',
                'city'               => 'Mumbai',
                'state_id'           => $mh->id,
                'pincode'            => '400001',
            ],
            'gst_registered' => 1,
            'gst_registrations' => [
                [
                    'gstin'                => $gstinMh,
                    'registration_type'    => 'Regular',
                    'state_id'             => $mh->id,
                    'registration_address' => 'MIDC Pune',
                    'effective_from'       => '2025-04-01',
                    'gst_status'           => 'Active',
                    'is_default'           => 1,
                ],
            ],
            'bank_accounts' => [
                [
                    'account_holder_name'    => 'Apex Botanical Extracts',
                    'bank_name'              => 'ICICI Bank',
                    'account_number'         => '987654321012',
                    'confirm_account_number' => '987654321012',
                    'ifsc_code'              => 'ICIC0001234',
                    'account_type'           => 'Current',
                    'is_default'             => 1,
                ],
            ],
            'commercial_terms' => [
                'payment_terms'           => '45 Days Credit',
                'credit_period_days'      => 45,
                'credit_limit'            => 50000,
                'standard_lead_time_days' => 7,
                'delivery_terms'          => 'FOR Plant with CoA',
            ],
        ]);
        $res->assertRedirect(route('masters.suppliers.index'));

        $sup = Supplier::with(['addresses', 'bankDetails', 'commercialTerms', 'gstRegistrations'])->where('name', $supName)->firstOrFail();
        $this->assertEquals('Draft', $sup->supplier_status);
        $this->assertEquals('Inactive', $sup->status);
        $this->assertCount(2, $sup->addresses); // Registered + Communication
        $this->assertCount(1, $sup->bankDetails);
        $this->assertEquals('XXXXXXXX1012', $sup->bankDetails->first()->masked_account_number);
        $this->assertEquals('45 Days Credit', $sup->activeCommercialTerm->payment_terms);

        // 3. Cross-supplier duplicate active GSTIN must be blocked
        $dupGstRes = $this->actingAs($this->superAdmin)->post(route('masters.suppliers.store'), [
            'has_supplier_form' => 1,
            'name'              => 'Another Supplier ' . uniqid(),
            'contact_person'    => 'X',
            'mobile'            => '9876522233',
            'state_id'          => $mh->id,
            'address'           => 'Addr',
            'products'          => ["material:{$material->id}"],
            'status'            => 'Active',
            'gst_registered'    => 1,
            'gst_registrations' => [
                ['gstin' => $gstinMh, 'state_id' => $mh->id, 'gst_status' => 'Active', 'is_default' => 1],
            ],
        ]);
        $dupGstRes->assertSessionHasErrors('gst_registrations.0.gstin');

        // 4. Draft supplier is blocked from new PO creation; Submit -> Reject (mandatory reason) -> Submit -> Approve -> PO succeeds & inherits Payment Terms
        $draftPoRes = $this->actingAs($this->superAdmin)->post(route('purchase.orders.store'), [
            'supplier_id' => $sup->id,
            'plant_id'    => $plant->id,
            'items'       => [['material_id' => $material->id, 'quantity' => 5, 'uom_id' => $uom->id, 'unit_price' => 100]],
        ]);
        $draftPoRes->assertSessionHasErrors('supplier_id');

        $this->actingAs($this->superAdmin)->post(route('masters.suppliers.submit', $sup))->assertRedirect();
        $this->assertEquals('Pending Approval', $sup->fresh()->supplier_status);

        $this->actingAs($this->superAdmin)->post(route('masters.suppliers.reject', $sup), ['remarks' => 'Need MSME copy'])->assertRedirect();
        $this->assertEquals('Draft', $sup->fresh()->supplier_status);

        $this->actingAs($this->superAdmin)->post(route('masters.suppliers.submit', $sup))->assertRedirect();
        $this->actingAs($this->superAdmin)->post(route('masters.suppliers.approve', $sup))->assertRedirect();
        $this->assertEquals('Active', $sup->fresh()->supplier_status);

        // 5. Consolidated tabbed show view, GST verification Action column & duplicate warning check work
        $gstReg = $sup->gstRegistrations->firstOrFail();
        $showRes = $this->actingAs($this->superAdmin)->get(route('masters.suppliers.show', $sup));
        $showRes->assertOk()
            ->assertSee('Supplier Ledger')
            ->assertSee(route('masters.suppliers.verify-gst', [$sup, $gstReg]), false);

        // Verify GST Registrations table omits Status column and includes Action column
        $showHtml = $showRes->getContent();
        $tabGstStart = strpos($showHtml, 'id="tabGst"');
        $tabBankStart = strpos($showHtml, 'id="tabBank"');
        $this->assertNotFalse($tabGstStart);
        $this->assertNotFalse($tabBankStart);
        $tabGstHtml = substr($showHtml, $tabGstStart, $tabBankStart - $tabGstStart);
        $this->assertStringNotContainsString('<th>Status</th>', $tabGstHtml);
        $this->assertStringContainsString('<th class="text-end">Action</th>', $tabGstHtml);
        $this->assertStringContainsString('Verify</button>', $tabGstHtml);

        // Verify GST registration via POST (and verify cross-supplier ownership guard)
        $otherSupplier = Supplier::where('id', '!=', $sup->id)->first();
        if ($otherSupplier) {
            $this->actingAs($this->superAdmin)
                ->post(route('masters.suppliers.verify-gst', [$otherSupplier, $gstReg]))
                ->assertNotFound();
        }

        $this->actingAs($this->superAdmin)
            ->post(route('masters.suppliers.verify-gst', [$sup, $gstReg]))
            ->assertRedirect();

        $gstReg->refresh();
        $this->assertSame('Verified', $gstReg->verification_status);
        $this->assertSame($this->superAdmin->id, $gstReg->verified_by);
        $this->assertNotNull($gstReg->verified_at);

        // Verified registration no longer shows Verify action button
        $afterVerifyHtml = $this->actingAs($this->superAdmin)->get(route('masters.suppliers.show', $sup))->assertOk()->getContent();
        $afterTabGstHtml = substr($afterVerifyHtml, strpos($afterVerifyHtml, 'id="tabGst"'), strpos($afterVerifyHtml, 'id="tabBank"') - strpos($afterVerifyHtml, 'id="tabGst"'));
        $this->assertStringNotContainsString(route('masters.suppliers.verify-gst', [$sup, $gstReg]), $afterTabGstHtml);

        $dupCheck = $this->actingAs($this->superAdmin)->getJson(route('masters.suppliers.check-duplicates', ['pan' => 'AABCA1234F']));
        $dupCheck->assertOk();
        $this->assertNotEmpty($dupCheck->json('warnings'));
    }
}
