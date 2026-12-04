<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\Plant;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MasterUiAndFilterImprovementsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::where('email', 'admin@gmail.com')->first() ?? User::firstOrFail();
    }

    public function test_company_master_delete_actions_and_filters(): void
    {
        $unlinkedCode = 'CMP-DEL-' . substr(uniqid(), -4);
        $unlinkedCity = 'NashikTmp' . substr(uniqid(), -4);
        $unlinked = CompanySetting::create([
            'company_code' => $unlinkedCode,
            'company_name' => 'Deleteable Temp Botanical Co ' . uniqid(),
            'city' => $unlinkedCity,
            'status' => 'Inactive',
        ]);

        // Index renders delete trash icon and no toggle-status form
        $indexRes = $this->actingAs($this->admin)->get(route('masters.companies.index'));
        $indexRes->assertOk()
            ->assertDontSee('toggle-status')
            ->assertSee($unlinkedCode)
            ->assertSee(route('masters.companies.destroy', $unlinked), false);

        // Search and status filter return matching record
        $searchRes = $this->actingAs($this->admin)->get(route('masters.companies.index', [
            'search' => $unlinkedCity,
            'status' => 'Inactive',
        ]));
        $searchRes->assertOk()
            ->assertSee($unlinked->company_name)
            ->assertDontSee('COMP-001');

        // Primary company #1 cannot be deleted
        $primaryDeleteRes = $this->actingAs($this->admin)
            ->deleteJson(route('masters.companies.destroy', 1));
        $primaryDeleteRes->assertStatus(422);

        // Linked company cannot be deleted
        $linked = CompanySetting::create([
            'company_code' => 'CMP-LNK-' . substr(uniqid(), -4),
            'company_name' => 'Linked Temp Co ' . uniqid(),
            'status' => 'Active',
        ]);
        Plant::create([
            'company_id' => $linked->id,
            'code' => 'PL-LNK-' . substr(uniqid(), -4),
            'name' => 'Linked Plant ' . uniqid(),
            'status' => 'Active',
        ]);
        $linkedDeleteRes = $this->actingAs($this->admin)
            ->deleteJson(route('masters.companies.destroy', $linked));
        $linkedDeleteRes->assertStatus(422);
        $this->assertNotNull(CompanySetting::find($linked->id));

        // Unlinked company deletes cleanly
        $deleteRes = $this->actingAs($this->admin)
            ->deleteJson(route('masters.companies.destroy', $unlinked));
        $deleteRes->assertOk();
        $this->assertNull(CompanySetting::find($unlinked->id));
    }

    public function test_department_edit_form_shows_full_fields_and_updates_all_changes(): void
    {
        $plant1 = Plant::create([
            'code' => 'PL-D1-' . substr(uniqid(), -4),
            'name' => 'Dept Test Plant One',
            'status' => 'Active',
        ]);
        $plant2 = Plant::create([
            'code' => 'PL-D2-' . substr(uniqid(), -4),
            'name' => 'Dept Test Plant Two',
            'status' => 'Active',
        ]);

        $origCode = 'DPT-O-' . substr(uniqid(), -4);
        $dept = Department::create([
            'code' => $origCode,
            'name' => 'Original Temp Department',
            'plant_id' => $plant1->id,
            'plant_code' => $plant1->code,
            'department_head' => 'Initial Head',
            'status' => 'Active',
        ]);

        // Full edit page renders Code, Department Name, Plant dropdown, Department Head, and Active checkbox
        $editRes = $this->actingAs($this->admin)->get(route('masters.departments.edit', $dept));
        $editRes->assertOk()
            ->assertSee('name="code"', false)
            ->assertSee('name="name"', false)
            ->assertSee('name="plant_id"', false)
            ->assertSee('name="department_head"', false)
            ->assertSee('name="status"', false)
            ->assertSee('Dept Test Plant Two')
            ->assertDontSee('disabled', false);

        // Update all fields including code, plant_id, department_head, and Inactive status
        $updatedCode = 'DPT-U-' . substr(uniqid(), -4);
        $updateRes = $this->actingAs($this->admin)->put(route('masters.departments.update', $dept), [
            'code' => $updatedCode,
            'name' => 'Updated Full Department',
            'plant_id' => $plant2->id,
            'department_head' => 'Updated Manager',
            'status' => 'Inactive',
        ]);
        $updateRes->assertRedirect(route('masters.departments.index'));

        $dept->refresh();
        $this->assertSame($updatedCode, $dept->code);
        $this->assertSame('Updated Full Department', $dept->name);
        $this->assertSame($plant2->id, $dept->plant_id);
        $this->assertSame($plant2->code, $dept->plant_code);
        $this->assertSame('Updated Manager', $dept->department_head);
        $this->assertSame('Inactive', $dept->status);

        // Clearing plant_id clears both plant_id and plant_code and restores Active
        $clearPlantRes = $this->actingAs($this->admin)->put(route('masters.departments.update', $dept), [
            'code' => $updatedCode,
            'name' => 'Updated Full Department',
            'plant_id' => '',
            'department_head' => 'Updated Manager',
            'status' => 'Active',
        ]);
        $clearPlantRes->assertRedirect(route('masters.departments.index'));

        $dept->refresh();
        $this->assertNull($dept->plant_id);
        $this->assertNull($dept->plant_code);
        $this->assertSame('Active', $dept->status);
    }

    public function test_employee_master_appears_after_storage_locations_in_navigation(): void
    {
        $res = $this->actingAs($this->admin)->get(route('masters.companies.index'));
        $res->assertOk();
        $html = $res->getContent();

        $storageDesktopPos = strpos($html, 'Storage Locations &amp; Bins');
        if ($storageDesktopPos === false) {
            $storageDesktopPos = strpos($html, 'Storage Locations & Bins');
        }
        $employeeDesktopPos = strpos($html, 'Employee Master', $storageDesktopPos ?: 0);

        $this->assertNotFalse($storageDesktopPos);
        $this->assertNotFalse($employeeDesktopPos);
        $this->assertGreaterThan($storageDesktopPos, $employeeDesktopPos);

        // Mobile sidebar section #mMasters
        $mobileStart = strpos($html, 'id="mMasters"');
        $this->assertNotFalse($mobileStart);
        $storageMobilePos = strpos($html, '>Storage Locations</a>', $mobileStart);
        $employeeMobilePos = strpos($html, '>Employee Master</a>', $mobileStart);
        $this->assertNotFalse($storageMobilePos);
        $this->assertNotFalse($employeeMobilePos);
        $this->assertGreaterThan($storageMobilePos, $employeeMobilePos);
    }

    public function test_index_tables_have_no_status_toggle_forms(): void
    {
        $routes = [
            'masters.companies.index',
            'masters.material-categories.index',
            'masters.materials.index',
            'masters.states.index',
            'masters.uoms.index',
            'masters.activities.index',
            'masters.categories.index',
            'masters.customers.index',
            'masters.employees.index',
            'masters.parameters.index',
            'masters.plants.index',
            'masters.products.index',
            'masters.qc-tests.index',
            'masters.stages.index',
            'masters.suppliers.index',
            'admin.users.index',
            'recipe.index',
        ];

        foreach ($routes as $routeName) {
            $res = $this->actingAs($this->admin)->get(route($routeName));
            $res->assertOk();
            $res->assertDontSee('toggle-status', false);
        }

        // Warehouse & Location Type listings expose row-level Activate / Deactivate per FRD
        $this->actingAs($this->admin)->get(route('masters.warehouses.index'))
            ->assertOk()
            ->assertSee('toggle-status', false);

        $this->actingAs($this->admin)->get(route('masters.location-types.index'))
            ->assertOk()
            ->assertSee('toggle-status', false);

        // Preserve existing state master invariant: no delete buttons on states index
        $this->actingAs($this->admin)->get(route('masters.states.index'))
            ->assertDontSee('btn-action-delete');
    }

    public function test_inventory_and_production_search_filters_execute_cleanly(): void
    {
        $this->actingAs($this->admin)->get(route('inventory.stock.lots', ['status' => 'Available', 'search' => 'LOT']))->assertOk();
        $this->actingAs($this->admin)->get(route('inventory.stock.lots', ['status' => 'Quarantine']))->assertOk();
        $this->actingAs($this->admin)->get(route('inventory.stock.lots', ['status' => 'Reserved']))->assertOk();
        $this->actingAs($this->admin)->get(route('inventory.stock.ledger', ['search' => 'LOT']))->assertOk();
        $this->actingAs($this->admin)->get(route('production.rework.index', ['search' => 'BATCH']))->assertOk();
        $this->actingAs($this->admin)->get(route('inventory.wip.index', ['search' => 'BATCH']))->assertOk();

        $appJs = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString('LIVE_FILTER_DEBOUNCE_MS', $appJs);
        $this->assertStringContainsString('isLiveFilterForm', $appJs);
    }
}
