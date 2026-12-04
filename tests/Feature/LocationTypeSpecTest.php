<?php

namespace Tests\Feature;

use App\Models\LocationType;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LocationTypeSpecTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionService::class)->ensurePermissionsExist();
        $this->admin = User::firstOrFail();
    }

    public function test_location_type_crud_and_custom_dynamic_levels(): void
    {
        $resIndex = $this->actingAs($this->admin)->get(route('masters.location-types.index'));
        $resIndex->assertStatus(200)->assertSee('Rack');

        $resCreate = $this->actingAs($this->admin)->post(route('masters.location-types.store'), [
            'code'                     => 'CRYO_POD',
            'name'                     => 'Cryo Pod',
            'parent_location_type_id'  => '',
            'hierarchy_sequence'       => 1,
            'can_have_children'        => '1',
            'allow_multiple_children'  => '1',
            'allow_inventory_storage'  => '1',
            'default_numbering_prefix' => 'CP',
            'default_numbering_format' => 'NUMERIC_PADDED',
            'default_digits'           => 3,
            'default_separator'        => '-',
            'status'                   => 'Active',
        ]);
        $resCreate->assertRedirect(route('masters.location-types.index'));
        $this->assertDatabaseHas('location_types', ['code' => 'CRYO_POD', 'name' => 'Cryo Pod']);

        $cryo = LocationType::where('code', 'CRYO_POD')->firstOrFail();
        $this->assertEquals('CP001', $cryo->formatSequenceNumber(1));
    }

    public function test_prevents_warehouse_name_terminal_parent_and_circular_hierarchy(): void
    {
        // Reject WAREHOUSE as a Location Type
        $resWh = $this->actingAs($this->admin)->post(route('masters.location-types.store'), [
            'code'                    => 'WAREHOUSE',
            'name'                    => 'Warehouse',
            'hierarchy_sequence'      => 1,
            'can_have_children'       => '1',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '0',
            'status'                  => 'Active',
        ]);
        $resWh->assertSessionHasErrors('name');

        // Reject selecting terminal type (can_have_children = false) as parent
        $terminal = LocationType::create([
            'code'                    => 'LEAF_' . uniqid(),
            'name'                    => 'Leaf Node ' . uniqid(),
            'hierarchy_sequence'      => 1,
            'can_have_children'       => false,
            'allow_multiple_children' => false,
            'allow_inventory_storage' => true,
            'status'                  => 'Active',
        ]);
        $resLeaf = $this->actingAs($this->admin)->post(route('masters.location-types.store'), [
            'code'                    => 'CHILD_BAD_' . uniqid(),
            'name'                    => 'Bad Child ' . uniqid(),
            'parent_location_type_id' => $terminal->id,
            'hierarchy_sequence'      => 2,
            'can_have_children'       => '0',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '1',
            'status'                  => 'Active',
        ]);
        $resLeaf->assertSessionHasErrors('parent_location_type_id');

        // Reject circular hierarchy (A -> B, then try updating A parent to B)
        $a = LocationType::create([
            'code' => 'CYC_A_' . uniqid(), 'name' => 'Cycle A ' . uniqid(),
            'hierarchy_sequence' => 1, 'can_have_children' => true, 'allow_multiple_children' => true, 'status' => 'Active',
        ]);
        $b = LocationType::create([
            'code' => 'CYC_B_' . uniqid(), 'name' => 'Cycle B ' . uniqid(),
            'parent_location_type_id' => $a->id, 'hierarchy_sequence' => 2, 'can_have_children' => true, 'allow_multiple_children' => true, 'status' => 'Active',
        ]);
        $resCyc = $this->actingAs($this->admin)->put(route('masters.location-types.update', $a), [
            'code'                    => $a->code,
            'name'                    => $a->name,
            'parent_location_type_id' => $b->id,
            'hierarchy_sequence'      => 3,
            'can_have_children'       => '1',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '0',
            'status'                  => 'Active',
        ]);
        $resCyc->assertSessionHasErrors('parent_location_type_id');

        // Reject deactivating parent A while active child B exists
        $resDeact = $this->actingAs($this->admin)->post(route('masters.location-types.toggle-status', $a));
        $resDeact->assertSessionHas('error');
        $this->assertEquals('Active', $a->fresh()->status);
    }

    public function test_location_type_id_display_case_insensitive_uniqueness_active_parent_and_views(): void
    {
        // 1. Create form displays Location Type ID as Auto-generated
        $this->actingAs($this->admin)->get(route('masters.location-types.create'))
            ->assertOk()
            ->assertSee('Location Type ID')
            ->assertSee('Auto-generated');

        // 2. Store normalizes code (uppercase + trim) and name (trim) and returns JSON for modal requests
        $uniq = substr(uniqid(), -5);
        $rawCode = "  cryo_x_{$uniq}  ";
        $rawName = "  Cryo Vault {$uniq}  ";
        $expectedCode = strtoupper(trim($rawCode));
        $expectedName = trim($rawName);

        $this->actingAs($this->admin)->postJson(route('masters.location-types.store'), [
            'code'                     => $rawCode,
            'name'                     => $rawName,
            'description'              => 'Sub-zero botanical vault',
            'parent_location_type_id'  => '',
            'hierarchy_sequence'       => 1,
            'can_have_children'        => '1',
            'allow_multiple_children'  => '1',
            'allow_inventory_storage'  => '1',
            'default_numbering_prefix' => 'CV',
            'default_numbering_format' => 'NUMERIC_PADDED',
            'default_digits'           => 2,
            'default_separator'        => '-',
            'remarks'                  => 'Keep below -20C',
            'status'                   => 'Active',
        ])->assertOk()->assertJson(['success' => true]);

        $vault = LocationType::where('code', $expectedCode)->firstOrFail();
        $this->assertEquals($expectedName, $vault->name);

        // 3. Edit form displays Location Type ID as #{id}
        $this->actingAs($this->admin)->get(route('masters.location-types.edit', $vault))
            ->assertOk()
            ->assertSee('Location Type ID')
            ->assertSee('#' . $vault->id);

        // 4. Case-insensitive uniqueness rejects duplicate code & name with whitespace/case variations
        $this->actingAs($this->admin)->postJson(route('masters.location-types.store'), [
            'code'                    => '  ' . strtolower($expectedCode) . '  ',
            'name'                    => '  ' . strtoupper($expectedName) . '  ',
            'hierarchy_sequence'      => 2,
            'can_have_children'       => '1',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '0',
            'status'                  => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['code', 'name']);

        // 5. Rejects Inactive parent on create and when changed on edit
        $inactiveParent = LocationType::create([
            'code'                    => 'INACT_P_' . $uniq,
            'name'                    => 'Inactive Parent ' . $uniq,
            'hierarchy_sequence'      => 1,
            'can_have_children'       => true,
            'allow_multiple_children' => true,
            'allow_inventory_storage' => false,
            'status'                  => 'Inactive',
        ]);

        $this->actingAs($this->admin)->postJson(route('masters.location-types.store'), [
            'code'                    => 'CHILD_INACT_' . $uniq,
            'name'                    => 'Child Of Inactive ' . $uniq,
            'parent_location_type_id' => $inactiveParent->id,
            'hierarchy_sequence'      => 2,
            'can_have_children'       => '0',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '1',
            'status'                  => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['parent_location_type_id']);

        $this->actingAs($this->admin)->putJson(route('masters.location-types.update', $vault), [
            'code'                    => $vault->code,
            'name'                    => $vault->name,
            'parent_location_type_id' => $inactiveParent->id,
            'hierarchy_sequence'      => 2,
            'can_have_children'       => '1',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '1',
            'status'                  => 'Active',
        ])->assertStatus(422)->assertJsonValidationErrors(['parent_location_type_id']);

        // 6. Unrelated edit succeeds if parent_location_type_id was already assigned to an inactive parent and left unchanged
        $legacyChild = LocationType::create([
            'code'                    => 'LEGACY_C_' . $uniq,
            'name'                    => 'Legacy Child ' . $uniq,
            'parent_location_type_id' => $inactiveParent->id,
            'hierarchy_sequence'      => 2,
            'can_have_children'       => false,
            'allow_multiple_children' => true,
            'allow_inventory_storage' => true,
            'status'                  => 'Active',
            'created_by'              => $this->admin->id,
            'updated_by'              => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->putJson(route('masters.location-types.update', $legacyChild), [
            'code'                    => $legacyChild->code,
            'name'                    => $legacyChild->name,
            'description'             => 'Updated description with unchanged parent',
            'parent_location_type_id' => $inactiveParent->id,
            'hierarchy_sequence'      => 2,
            'can_have_children'       => '0',
            'allow_multiple_children' => '1',
            'allow_inventory_storage' => '1',
            'remarks'                 => 'Updated remark',
            'status'                  => 'Active',
        ])->assertOk()->assertJson(['success' => true]);

        // 7. Listing shows Created Date, sortable headers, and row-level toggle-status form
        $indexRes = $this->actingAs($this->admin)->get(route('masters.location-types.index', [
            'sort' => 'created_at',
            'dir'  => 'desc',
        ]));
        $indexRes->assertOk()
            ->assertSee('Created Date')
            ->assertSee('sort=code', false)
            ->assertSee('sort=name', false)
            ->assertSee('sort=hierarchy_sequence', false)
            ->assertSee('sort=status', false)
            ->assertSee('sort=created_at', false)
            ->assertSee($vault->created_at->format('d-m-Y'))
            ->assertSee(route('masters.location-types.toggle-status', $vault), false);

        // 8. Row-level toggle-status activates/deactivates when no dependencies block it
        $this->actingAs($this->admin)->post(route('masters.location-types.toggle-status', $vault))
            ->assertSessionHas('success');
        $this->assertEquals('Inactive', $vault->fresh()->status);

        // 9. Show view displays Location Type ID, Description, Remarks, Created By/Date, Updated By/Date
        $showRes = $this->actingAs($this->admin)->get(route('masters.location-types.show', $vault->fresh()));
        $showRes->assertOk()
            ->assertSee('Location Type ID')
            ->assertSee('#' . $vault->id)
            ->assertSee('Sub-zero botanical vault')
            ->assertSee('Keep below -20C')
            ->assertSee($this->admin->name)
            ->assertSee($vault->created_at->format('d-m-Y H:i'))
            ->assertSee($vault->fresh()->updated_at->format('d-m-Y H:i'));
    }
}
