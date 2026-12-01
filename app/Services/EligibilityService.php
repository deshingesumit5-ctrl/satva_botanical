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

    protected function evaluateMaterialFlag(Material $material, string $flag, bool $defaultWhenNoCategory = true, bool $blockDraft = true): bool
    {
        if ($blockDraft && $material->isDraft()) {
            return false;
        }
        $cat = $this->resolveCategory($material);
        $catAllowed = $cat ? (bool) $cat->$flag : $defaultWhenNoCategory;
        if (!$catAllowed) {
            return false;
        }
        $attrs = $material->getAttributes();
        if (array_key_exists($flag, $attrs) && $attrs[$flag] !== null) {
            return (bool) $attrs[$flag];
        }
        return $catAllowed;
    }

    public function canPurchase(Material $material): bool
    {
        return $this->evaluateMaterialFlag($material, 'purchase_applicable', true, true);
    }

    public function canConsume(Material $material): bool
    {
        return $this->evaluateMaterialFlag($material, 'production_consumption_applicable', true, true);
    }

    public function canOutput(Material $material): bool
    {
        return $this->evaluateMaterialFlag($material, 'production_output_applicable', false, true);
    }

    public function isInventoryItem(Material $material): bool
    {
        $cat = $this->resolveCategory($material);
        if ($cat && !$cat->inventory_applicable) {
            return false;
        }
        $attrs = $material->getAttributes();
        if (array_key_exists('inventory_applicable', $attrs) && $attrs['inventory_applicable'] !== null) {
            return (bool) $attrs['inventory_applicable'];
        }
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

        if (!$this->evaluateMaterialFlag($item, 'sales_applicable', false, true)) {
            return false;
        }

        $attrs = $item->getAttributes();
        if (array_key_exists('is_saleable', $attrs) && $attrs['is_saleable'] !== null) {
            return (bool) $attrs['is_saleable'];
        }

        return true;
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
