<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LocationType extends Model
{
    use SoftDeletes;

    protected $table = 'location_types';

    protected $guarded = [];

    protected $casts = [
        'hierarchy_sequence'      => 'integer',
        'can_have_children'       => 'boolean',
        'allow_multiple_children' => 'boolean',
        'allow_inventory_storage' => 'boolean',
        'default_digits'          => 'integer',
    ];

    public const NUMBERING_FORMATS = [
        'NUMERIC_PADDED' => 'Numeric Padded (01, 02...)',
        'NUMERIC'        => 'Numeric Plain (1, 2...)',
        'ALPHA'          => 'Alphabetic (A, B...)',
    ];

    public function parentType()
    {
        return $this->belongsTo(self::class, 'parent_location_type_id');
    }

    public function childTypes()
    {
        return $this->hasMany(self::class, 'parent_location_type_id')->orderBy('hierarchy_sequence')->orderBy('name');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    /**
     * Prevent self-parenting or circular parent-child loops.
     */
    public function wouldCreateCycle(?int $candidateParentId): bool
    {
        if (!$candidateParentId) {
            return false;
        }
        if ($this->exists && (int) $candidateParentId === (int) $this->id) {
            return true;
        }

        $visited = $this->exists ? [(int) $this->id] : [];
        $currentId = (int) $candidateParentId;
        $steps = 0;

        while ($currentId > 0 && $steps < 50) {
            if (in_array($currentId, $visited, true)) {
                return true;
            }
            $visited[] = $currentId;
            $parent = self::withTrashed()->select(['id', 'parent_location_type_id'])->find($currentId);
            if (!$parent || !$parent->parent_location_type_id) {
                break;
            }
            $currentId = (int) $parent->parent_location_type_id;
            $steps++;
        }

        return false;
    }

    /**
     * Check active dependencies across child location types, configured structures, and generated locations.
     */
    public function dependencyBlockers(): array
    {
        $blockers = [];

        $activeChildTypes = $this->childTypes()->where('status', 'Active')->count();
        if ($activeChildTypes > 0) {
            $blockers[] = "{$activeChildTypes} active child location type(s) reference this as their parent.";
        }

        if (Schema::hasTable('warehouse_location_structure_details')) {
            $structCount = DB::table('warehouse_location_structure_details')
                ->join('warehouse_location_structures', 'warehouse_location_structures.id', '=', 'warehouse_location_structure_details.structure_id')
                ->where('warehouse_location_structure_details.location_type_id', $this->id)
                ->whereIn('warehouse_location_structures.status', ['Draft', 'Confirmed', 'Active'])
                ->count();
            if ($structCount > 0) {
                $blockers[] = "Used in {$structCount} active/configured Warehouse Location Structure definition(s).";
            }
        }

        if (Schema::hasColumn('storage_locations', 'location_type_id')) {
            $locCount = DB::table('storage_locations')
                ->whereNull('deleted_at')
                ->where('location_type_id', $this->id)
                ->where('status', 'Active')
                ->count();
            if ($locCount > 0) {
                $blockers[] = "{$locCount} active storage location record(s) use this type.";
            }
        }

        return $blockers;
    }

    public function formatSequenceNumber(int $index, ?string $customPrefix = null, ?int $customDigits = null, ?string $customFormat = null): string
    {
        $prefix = $customPrefix !== null ? $customPrefix : ($this->default_numbering_prefix ?? '');
        $digits = $customDigits !== null ? $customDigits : (int) ($this->default_digits ?? 2);
        $format = $customFormat ?: ($this->default_numbering_format ?? 'NUMERIC_PADDED');

        if ($format === 'ALPHA') {
            $num = $index - 1;
            $alpha = '';
            do {
                $alpha = chr(65 + ($num % 26)) . $alpha;
                $num = intdiv($num, 26) - 1;
            } while ($num >= 0);
            return $prefix . $alpha;
        }

        if ($format === 'NUMERIC') {
            return $prefix . (string) $index;
        }

        return $prefix . str_pad((string) $index, max(1, $digits), '0', STR_PAD_LEFT);
    }

    public static function generateNextCode(): string
    {
        $seq = static::withTrashed()->count() + 1;
        do {
            $code = 'LTYPE-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $exists = static::withTrashed()->where('code', $code)->exists();
            $seq++;
        } while ($exists);

        return $code;
    }
}
