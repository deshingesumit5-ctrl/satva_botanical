<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaterialCategory extends Model
{
    use SoftDeletes;

    protected $table = 'material_categories';

    protected $guarded = [];

    protected $casts = [
        'purchase_applicable'               => 'boolean',
        'production_consumption_applicable' => 'boolean',
        'production_output_applicable'      => 'boolean',
        'inventory_applicable'              => 'boolean',
        'sales_applicable'                  => 'boolean',
        'qc_applicable'                     => 'boolean',
    ];

    public const FLAG_FIELDS = [
        'purchase_applicable'               => 'Purchase Applicable',
        'production_consumption_applicable' => 'Production Consumption Applicable',
        'production_output_applicable'      => 'Production Output Applicable',
        'inventory_applicable'              => 'Inventory Applicable',
        'sales_applicable'                  => 'Sales Applicable',
        'qc_applicable'                     => 'QC Applicable',
    ];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function defaultUom()
    {
        return $this->belongsTo(Uom::class, 'default_uom_id');
    }

    public function materials()
    {
        return $this->hasMany(Material::class, 'category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'Active');
    }

    /**
     * Walk up parent pointers safely (cycle-protected) and return ancestors top-down.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function ancestors(): \Illuminate\Support\Collection
    {
        $chain = collect();
        $visited = [$this->id => true];
        $current = $this->parent_id ? self::find($this->parent_id) : null;

        while ($current && !isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $chain->prepend($current);
            $current = $current->parent_id ? self::find($current->parent_id) : null;
        }

        return $chain;
    }

    /**
     * Hierarchical display path, e.g. "Chemicals > Acids".
     */
    public function getFullPathAttribute(): string
    {
        $names = $this->ancestors()->pluck('name')->all();
        $names[] = $this->name;

        return implode(' > ', array_filter($names));
    }

    /**
     * Check whether assigning $proposedParentId to this category would create a circular chain.
     */
    public function wouldCreateCycle(?int $proposedParentId): bool
    {
        if (!$proposedParentId) {
            return false;
        }
        if ($this->exists && (int) $proposedParentId === (int) $this->id) {
            return true;
        }
        if (!$this->exists) {
            return false;
        }

        $visited = [$this->id => true];
        $current = self::find($proposedParentId);

        while ($current) {
            if (isset($visited[$current->id])) {
                return true;
            }
            $visited[$current->id] = true;
            $current = $current->parent_id ? self::find($current->parent_id) : null;
        }

        return false;
    }

    /**
     * Dropdown options showing full path (e.g. "Chemicals > Acids"), active only plus an existing inactive record if editing.
     */
    public static function dropdownOptions(?int $includeId = null, ?int $excludeSelfAndDescendantsId = null)
    {
        $all = self::with('parent')->orderBy('name')->get();
        $excludedIds = [];

        if ($excludeSelfAndDescendantsId) {
            $excludedIds[$excludeSelfAndDescendantsId] = true;
            $changed = true;
            while ($changed) {
                $changed = false;
                foreach ($all as $item) {
                    if ($item->parent_id && isset($excludedIds[$item->parent_id]) && !isset($excludedIds[$item->id])) {
                        $excludedIds[$item->id] = true;
                        $changed = true;
                    }
                }
            }
        }

        return $all->filter(function (self $cat) use ($includeId, $excludedIds) {
            if (isset($excludedIds[$cat->id])) {
                return false;
            }
            return $cat->status === 'Active' || ($includeId && (int) $cat->id === (int) $includeId);
        })->sortBy(fn(self $c) => $c->full_path, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
