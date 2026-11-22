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
}
