<?php

namespace Database\Seeders;

use App\Models\Uom;
use Illuminate\Database\Seeder;

class UomSeeder extends Seeder
{
    public function run(): void
    {
        $uoms = [
            ['uom_name' => 'Kilogram',               'uom_code' => 'KG',   'uom_type' => 'Weight',           'decimal_precision' => 3],
            ['uom_name' => 'Gram',                   'uom_code' => 'GM',   'uom_type' => 'Weight',           'decimal_precision' => 2],
            ['uom_name' => 'Metric Ton',             'uom_code' => 'MT',   'uom_type' => 'Weight',           'decimal_precision' => 3],
            ['uom_name' => 'Milligram',              'uom_code' => 'MG',   'uom_type' => 'Weight',           'decimal_precision' => 2],
            ['uom_name' => 'Litre',                  'uom_code' => 'LTR',  'uom_type' => 'Volume',           'decimal_precision' => 3],
            ['uom_name' => 'Millilitre',             'uom_code' => 'ML',   'uom_type' => 'Volume',           'decimal_precision' => 2],
            ['uom_name' => 'Number',                 'uom_code' => 'NOS',  'uom_type' => 'Quantity / Count', 'decimal_precision' => 0],
            ['uom_name' => 'Piece',                  'uom_code' => 'PCS',  'uom_type' => 'Quantity / Count', 'decimal_precision' => 0],
            ['uom_name' => 'Bag',                    'uom_code' => 'BAG',  'uom_type' => 'Quantity / Count', 'decimal_precision' => 0],
            ['uom_name' => 'Drum',                   'uom_code' => 'DRM',  'uom_type' => 'Quantity / Count', 'decimal_precision' => 0],
            ['uom_name' => 'Minute',                 'uom_code' => 'MIN',  'uom_type' => 'Time',             'decimal_precision' => 2],
            ['uom_name' => 'Hour',                   'uom_code' => 'HR',   'uom_type' => 'Time',             'decimal_precision' => 2],
            ['uom_name' => 'Second',                 'uom_code' => 'SEC',  'uom_type' => 'Time',             'decimal_precision' => 0],
            ['uom_name' => 'Degree Celsius',         'uom_code' => '°C',   'uom_type' => 'Temperature',      'decimal_precision' => 2],
            ['uom_name' => 'Millimeter of Mercury',  'uom_code' => 'mmHg', 'uom_type' => 'Pressure',         'decimal_precision' => 2],
            ['uom_name' => 'Bar',                    'uom_code' => 'BAR',  'uom_type' => 'Pressure',         'decimal_precision' => 2],
            ['uom_name' => 'Meter',                  'uom_code' => 'MTR',  'uom_type' => 'Length',           'decimal_precision' => 2],
            ['uom_name' => 'Millimeter',             'uom_code' => 'MM',   'uom_type' => 'Length',           'decimal_precision' => 2],
        ];

        foreach ($uoms as $data) {
            $existing = Uom::withTrashed()
                ->whereRaw('LOWER(uom_code) = ?', [mb_strtolower($data['uom_code'])])
                ->first();

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $updates = [];
                if (empty($existing->uom_type)) {
                    $updates['uom_type'] = $data['uom_type'];
                }
                if ($existing->decimal_precision === null) {
                    $updates['decimal_precision'] = $data['decimal_precision'];
                }
                if (!empty($updates)) {
                    $existing->update($updates);
                }
                continue;
            }

            Uom::create([
                'uom_code'          => $data['uom_code'],
                'uom_name'          => $data['uom_name'],
                'uom_type'          => $data['uom_type'],
                'category'          => Uom::legacyCategoryForType($data['uom_type']),
                'decimal_precision' => $data['decimal_precision'],
                'is_stock_unit'     => Uom::isStockType($data['uom_type']),
                'status'            => 'Active',
            ]);
        }

        // Ensure existing process units not in the 18-row sample list have uom_type 'Other' when missing
        Uom::whereNull('uom_type')->orWhere('uom_type', '')->each(function (Uom $u) {
            $u->update(['uom_type' => Uom::normalizeUomType($u->category)]);
        });
    }
}
