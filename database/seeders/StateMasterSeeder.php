<?php

namespace Database\Seeders;

use App\Models\StateMaster;
use App\Models\StateMasterAudit;
use Illuminate\Database\Seeder;

class StateMasterSeeder extends Seeder
{
    public function run(): void
    {
        $states = [
            ['gst_state_code' => '01', 'state_name' => 'Jammu and Kashmir',                        'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '02', 'state_name' => 'Himachal Pradesh',                         'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '03', 'state_name' => 'Punjab',                                   'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '04', 'state_name' => 'Chandigarh',                               'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '05', 'state_name' => 'Uttarakhand',                              'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '06', 'state_name' => 'Haryana',                                  'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '07', 'state_name' => 'Delhi',                                    'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '08', 'state_name' => 'Rajasthan',                                'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '09', 'state_name' => 'Uttar Pradesh',                            'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '10', 'state_name' => 'Bihar',                                    'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '11', 'state_name' => 'Sikkim',                                   'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '12', 'state_name' => 'Arunachal Pradesh',                        'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '13', 'state_name' => 'Nagaland',                                 'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '14', 'state_name' => 'Manipur',                                  'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '15', 'state_name' => 'Mizoram',                                  'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '16', 'state_name' => 'Tripura',                                  'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '17', 'state_name' => 'Meghalaya',                                'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '18', 'state_name' => 'Assam',                                    'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '19', 'state_name' => 'West Bengal',                              'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '20', 'state_name' => 'Jharkhand',                                'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '21', 'state_name' => 'Odisha',                                   'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '22', 'state_name' => 'Chhattisgarh',                             'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '23', 'state_name' => 'Madhya Pradesh',                           'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '24', 'state_name' => 'Gujarat',                                  'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '26', 'state_name' => 'Dadra and Nagar Haveli and Daman and Diu', 'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '27', 'state_name' => 'Maharashtra',                              'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '28', 'state_name' => 'Andhra Pradesh (Legacy Reference)',        'state_type' => 'STATE',             'status' => 'Inactive', 'remarks' => 'Legacy reference, kept for historical data'],
            ['gst_state_code' => '29', 'state_name' => 'Karnataka',                                'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '30', 'state_name' => 'Goa',                                      'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '31', 'state_name' => 'Lakshadweep',                              'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '32', 'state_name' => 'Kerala',                                   'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '33', 'state_name' => 'Tamil Nadu',                               'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '34', 'state_name' => 'Puducherry',                               'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '35', 'state_name' => 'Andaman and Nicobar Islands',              'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '36', 'state_name' => 'Telangana',                                'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '37', 'state_name' => 'Andhra Pradesh',                           'state_type' => 'STATE',             'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '38', 'state_name' => 'Ladakh',                                   'state_type' => 'UNION_TERRITORY',   'status' => 'Active',   'remarks' => null],
            ['gst_state_code' => '97', 'state_name' => 'Other Territory',                          'state_type' => 'SPECIAL_REFERENCE', 'status' => 'Active',   'remarks' => null],
        ];

        foreach ($states as $data) {
            $existing = StateMaster::where('gst_state_code', $data['gst_state_code'])->first();
            if ($existing) {
                continue;
            }

            $state = StateMaster::create([
                'state_name'     => $data['state_name'],
                'gst_state_code' => $data['gst_state_code'],
                'state_type'     => $data['state_type'],
                'remarks'        => $data['remarks'],
                'status'         => $data['status'],
            ]);

            StateMasterAudit::create([
                'state_id'    => $state->id,
                'action_type' => 'CREATE',
                'old_values'  => null,
                'new_values'  => $state->toArray(),
                'changed_by'  => null,
                'changed_at'  => now(),
            ]);
        }
    }
}
