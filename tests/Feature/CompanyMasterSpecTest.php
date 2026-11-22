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
}
