<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseLocationStructureDetail extends Model
{
    protected $table = 'warehouse_location_structure_details';

    protected $guarded = [];

    protected $casts = [
        'hierarchy_sequence'      => 'integer',
        'number_of_children'      => 'integer',
        'starting_number'         => 'integer',
        'number_of_digits'        => 'integer',
        'allow_inventory_storage' => 'boolean',
        'expected_count'          => 'integer',
    ];

    public function structure()
    {
        return $this->belongsTo(WarehouseLocationStructure::class, 'structure_id');
    }

    public function locationType()
    {
        return $this->belongsTo(LocationType::class, 'location_type_id');
    }

    public function parentLocationType()
    {
        return $this->belongsTo(LocationType::class, 'parent_location_type_id');
    }

    public function formatSegment(int $seqNumber): string
    {
        $prefix = (string) ($this->location_code_prefix ?? '');
        $digits = max(1, (int) ($this->number_of_digits ?? 2));
        $format = $this->numbering_format ?? 'NUMERIC_PADDED';

        if ($format === 'ALPHA') {
            $num = $seqNumber - 1;
            $alpha = '';
            do {
                $alpha = chr(65 + ($num % 26)) . $alpha;
                $num = intdiv($num, 26) - 1;
            } while ($num >= 0);
            return $prefix . $alpha;
        }

        if ($format === 'NUMERIC') {
            return $prefix . (string) $seqNumber;
        }

        return $prefix . str_pad((string) $seqNumber, $digits, '0', STR_PAD_LEFT);
    }
}
