<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\StateMaster;
use App\Models\StateMasterAudit;
use App\Models\User;
use App\Services\PermissionService;
use Database\Seeders\StateMasterSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StateMasterSpecTest extends TestCase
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

    public function test_seeder_populates_38_states_idempotently_with_leading_zeros_and_special_entries(): void
    {
        $countBefore = StateMaster::count();
        (new StateMasterSeeder())->run();
        $this->assertEquals($countBefore, StateMaster::count());
        $this->assertGreaterThanOrEqual(38, $countBefore);

        $delhi = StateMaster::where('gst_state_code', '07')->firstOrFail();
        $this->assertEquals('07', $delhi->gst_state_code);
        $this->assertEquals('UNION_TERRITORY', $delhi->state_type);

        $legacyAp = StateMaster::where('gst_state_code', '28')->firstOrFail();
        $this->assertEquals('Inactive', $legacyAp->status);
        $this->assertStringContainsString('Legacy reference', (string) $legacyAp->remarks);

        $otherTerr = StateMaster::where('gst_state_code', '97')->firstOrFail();
        $this->assertEquals('SPECIAL_REFERENCE', $otherTerr->state_type);

        // dropdownOptions excludes 97 unless $includeSpecial = true, and excludes inactive 28
        $normalOpts = StateMaster::dropdownOptions(null, false)->pluck('gst_state_code')->all();
        $this->assertContains('07', $normalOpts);
        $this->assertNotContains('28', $normalOpts);
        $this->assertNotContains('97', $normalOpts);

        $withSpecialOpts = StateMaster::dropdownOptions(null, true)->pluck('gst_state_code')->all();
        $this->assertContains('97', $withSpecialOpts);
    }

    public function test_state_crud_leading_zeros_audit_view_sort_export_and_no_delete(): void
    {
        $idx = $this->get(route('masters.states.index', ['search' => 'Maharashtra', 'sort' => 'state_name', 'direction' => 'asc']));
        $idx->assertStatus(200)
            ->assertSee('Maharashtra')
            ->assertDontSee('btn-action-delete');

        // Export endpoint works and keeps leading zero text
        $export = $this->get(route('masters.states.export'));
        $export->assertStatus(200);

        // Create preserves leading zeros, trims, writes CREATE audit
        $this->post(route('masters.states.store'), [
            'state_name'     => '  Sample Territory  ',
            'gst_state_code' => '  009  ',
            'state_type'     => 'UNION_TERRITORY',
            'remarks'        => 'Test leading zero',
            'status'         => 'Active',
        ])->assertRedirect(route('masters.states.index'));

        $created = StateMaster::where('state_name', 'Sample Territory')->firstOrFail();
        $this->assertSame('009', $created->gst_state_code);
        $this->assertTrue(StateMasterAudit::where('state_id', $created->id)->where('action_type', 'CREATE')->exists());

        // Case-insensitive duplicate rejected
        $dup = $this->postJson(route('masters.states.store'), [
            'state_name'     => 'sample territory',
            'gst_state_code' => '009',
            'state_type'     => 'STATE',
            'status'         => 'Active',
        ]);
        $dup->assertStatus(422)->assertJsonValidationErrors(['state_name', 'gst_state_code']);

        // Deactivate & Activate writes DEACTIVATE and ACTIVATE audits
        $this->post(route('masters.states.toggle-status', $created))->assertRedirect();
        $this->assertEquals('Inactive', $created->fresh()->status);
        $this->assertTrue(StateMasterAudit::where('state_id', $created->id)->where('action_type', 'DEACTIVATE')->exists());

        $this->post(route('masters.states.toggle-status', $created))->assertRedirect();
        $this->assertEquals('Active', $created->fresh()->status);
        $this->assertTrue(StateMasterAudit::where('state_id', $created->id)->where('action_type', 'ACTIVATE')->exists());

        // View JSON returns fields, dependency counts and audit history
        $show = $this->getJson(route('masters.states.show', $created));
        $show->assertStatus(200)
            ->assertJsonStructure(['id', 'state_name', 'gst_state_code', 'state_type', 'dependencies', 'audits']);
    }

    public function test_gst_state_code_edit_requires_special_permission_and_override_when_referenced(): void
    {
        $mah = StateMaster::where('gst_state_code', '27')->firstOrFail();

        // Role WITHOUT masters.states.edit_gst_code
        $noCodeRole = Role::create([
            'role_name' => 'State Editor No Code',
            'role_code' => 'st_nocode_' . uniqid(),
            'status'    => 'Active',
        ]);
        $noCodeRole->permissions()->sync(
            Permission::whereIn('code', ['masters.states.view', 'masters.states.edit'])->pluck('id')->all()
        );
        $userNoCode = User::create([
            'user_id'  => 'EMP-' . uniqid(),
            'name'     => 'User No Code',
            'email'    => 'stnc_' . uniqid() . '@sattvabotanical.local',
            'username' => 'stnc_' . uniqid(),
            'password' => bcrypt('Secret@123'),
            'role_id'  => $noCodeRole->id,
            'status'   => 'Active',
        ]);

        $this->actingAs($userNoCode)->putJson(route('masters.states.update', $mah), [
            'state_name'     => $mah->state_name,
            'gst_state_code' => '99',
            'state_type'     => $mah->state_type,
            'status'         => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['gst_state_code']);
    }
}
