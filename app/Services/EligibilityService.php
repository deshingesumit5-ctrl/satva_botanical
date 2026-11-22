<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\Product;

class EligibilityService
{
    protected function resolveCategory(?Material $material): ?MaterialCategory
    {
        if (!$material) {
            return null;
        }
        if ($material->relationLoaded('category')) {
            return $material->category;
        }
        if ($material->category_id) {
            return MaterialCategory::find($material->category_id);
        }
        return null;
    }

    public function canPurchase(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        return $cat ? (bool) $cat->purchase_applicable : true;
    }

    public function canConsume(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        return $cat ? (bool) $cat->production_consumption_applicable : true;
    }

    public function canOutput(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        return $cat ? (bool) $cat->production_output_applicable : false;
    }

    public function isInventoryItem(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        if ($cat) {
            return (bool) $cat->inventory_applicable;
        }
        return (bool) ($material->lot_tracking ?? true);
    }

    /**
     * Sales eligibility combines category sales_applicable and the item's own
     * saleable setting when one exists.
     */
    public function canSell(Material|Product $item): bool
    {
        if ($item instanceof Product) {
            return (bool) ($item->is_saleable ?? false);
        }

        $cat = $this->resolveCategory($item);
        if ($cat && !$cat->sales_applicable) {
            return false;
        }

        // If Material carries an explicit saleable setting, honor it as an intersection
        $attrs = $item->getAttributes();
        if (array_key_exists('is_saleable', $attrs) && $attrs['is_saleable'] !== null) {
            return (bool) $attrs['is_saleable'];
        }

        return $cat ? (bool) $cat->sales_applicable : false;
    }

    /**
     * QC Applicability comes from the category. A material's own qc_required
     * setting is enabled only when its category allows QC (and category never forces QC on its own).
     */
    public function qcApplicable(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        return $cat ? (bool) $cat->qc_applicable : true;
    }

    public function qcRequiredForMaterial(Material $material): bool
    {
        return $this->qcApplicable($material) && (bool) ($material->qc_required ?? false);
    }
}
