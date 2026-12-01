<?php

namespace App\Services;

use App\Models\Material;
use App\Models\MaterialAuditLog;
use App\Models\MaterialCategory;
use App\Models\MaterialInitialStock;
use App\Models\MaterialInitialStockDetail;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\User;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MaterialFinalizationService
{
    public function __construct(
        protected DocumentNumberService $docService,
        protected StockService $stockService
    ) {
    }

    /**
     * Save a new or existing material as Draft without creating operational stock or lots.
     */
    public function saveDraft(array $data, ?Material $existing = null, ?User $user = null): Material
    {
        return DB::transaction(function () use ($data, $existing, $user) {
            if ($existing && !$existing->isDraft()) {
                throw ValidationException::withMessages([
                    '_general' => ['Only Draft materials can be saved as Draft.'],
                ]);
            }

            $material = $this->persistMaterialAttributes($data, $existing, Material::STATUS_DRAFT, $user);
            $this->persistDraftInitialStock($material, $data, $user);

            $action = $existing ? 'Draft Save' : 'Create';
            $this->recordAudit($material, $action, null, null, 'Saved material as Draft', $user);
            AuditService::log('masters', $material->material_code, 'draft_save_material', null, $material->toArray(), 'Saved material as Draft');

            return $material->fresh(['category', 'baseUom', 'initialStock.details']);
        });
    }

    /**
     * Finalize a Draft (or newly created) material and atomically post Initial Stock if configured.
     */
    public function finalize(Material $material, ?array $data = null, ?User $user = null): Material
    {
        return DB::transaction(function () use ($material, $data, $user) {
            /** @var Material $locked */
            $locked = Material::where('id', $material->id)->lockForUpdate()->firstOrFail();

            if ($locked->initial_stock_posted) {
                throw ValidationException::withMessages([
                    '_general' => ['Initial Stock has already been posted for this material. Duplicate posting is not permitted.'],
                ]);
            }

            if (!$locked->isDraft()) {
                throw ValidationException::withMessages([
                    '_general' => ['Only Draft materials can be finalized.'],
                ]);
            }

            if ($data !== null) {
                $locked = $this->persistMaterialAttributes($data, $locked, Material::STATUS_DRAFT, $user);
                $this->persistDraftInitialStock($locked, $data, $user);
                $locked->refresh();
            }

            $this->validateForFinalization($locked);

            $initialStock = $locked->initialStock()->with('details')->first();
            $hasStock = (bool) $locked->initial_stock_available;

            if ($hasStock) {
                if (!$locked->inventory_applicable) {
                    throw ValidationException::withMessages([
                        'initial_stock_available' => ['Initial Stock is permitted only when Inventory Applicable is enabled.'],
                    ]);
                }

                if (!$initialStock || $initialStock->details->isEmpty()) {
                    throw ValidationException::withMessages([
                        'initial_stock_rows' => ['At least one valid Initial Lot & Location Allocation row is required before Final Save.'],
                    ]);
                }

                $this->postInitialStockAtomically($locked, $initialStock, $user);
                $locked->initial_stock_posted = true;
                $locked->initial_stock_posted_at = now();
            }

            $locked->material_status = Material::STATUS_FINALIZED;
            $locked->status = 'Active';
            $locked->finalized_by = $user?->id;
            $locked->finalized_at = now();
            $locked->updated_by = $user?->id;
            $locked->save();

            $this->recordAudit($locked, 'Finalize', 'material_status', Material::STATUS_DRAFT, Material::STATUS_FINALIZED, $user);
            AuditService::log('masters', $locked->material_code, 'finalize_material', null, $locked->toArray(), 'Finalized material master');

            return $locked->fresh(['category', 'baseUom', 'initialStock.details.warehouse', 'initialStock.details.storageLocation']);
        });
    }

    /**
     * Update a Finalized or Inactive material's permitted fields with dependency validation.
     */
    public function updateFinalized(Material $material, array $data, ?User $user = null): Material
    {
        return DB::transaction(function () use ($material, $data, $user) {
            /** @var Material $locked */
            $locked = Material::where('id', $material->id)->lockForUpdate()->firstOrFail();

            $errors = [];
            $hasDeps = $locked->hasOperationalDependencies() || $locked->initial_stock_posted;

            if (isset($data['material_code']) && trim((string) $data['material_code']) !== trim((string) $locked->material_code)) {
                $errors['material_code'] = ['Material Code cannot be modified after finalization.'];
            }
            if (isset($data['base_uom_id']) && (int) $data['base_uom_id'] !== (int) $locked->base_uom_id) {
                $errors['base_uom_id'] = ['Fixed UOM cannot be changed after material finalization.'];
            }
            if (array_key_exists('lot_tracking', $data) && (bool) $data['lot_tracking'] !== (bool) $locked->lot_tracking) {
                $errors['lot_tracking'] = ['Lot Tracking Mandatory cannot be modified after finalization.'];
            }
            if ($hasDeps && array_key_exists('inventory_applicable', $data) && (bool) $data['inventory_applicable'] !== (bool) $locked->inventory_applicable) {
                $errors['inventory_applicable'] = ['Inventory Applicable cannot be changed once stock or operational transactions exist.'];
            }
            if ($hasDeps && array_key_exists('qc_required', $data) && (bool) $data['qc_required'] !== (bool) $locked->qc_required) {
                $errors['qc_required'] = ['QC Applicable cannot be changed while stock or QC dependencies exist.'];
            }

            if (!empty($errors)) {
                throw ValidationException::withMessages($errors);
            }

            $old = $locked->toArray();

            $category = !empty($data['category_id'])
                ? MaterialCategory::findOrFail($data['category_id'])
                : $locked->category;

            if ($category && (int) $category->id !== (int) $locked->category_id && $category->status !== 'Active') {
                throw ValidationException::withMessages(['category_id' => ['Selected Material Category must be Active.']]);
            }

            $shelfLifeApplicable = array_key_exists('shelf_life_applicable', $data)
                ? (bool) $data['shelf_life_applicable']
                : (bool) $locked->shelf_life_applicable;
            $shelfLifeDays = $shelfLifeApplicable
                ? ($data['shelf_life_days'] ?? $data['shelf_life'] ?? $locked->shelf_life_days ?? $locked->shelf_life)
                : null;

            $gstApplicable = array_key_exists('gst_applicable', $data)
                ? (bool) $data['gst_applicable']
                : (bool) $locked->gst_applicable;
            $gstRate = $gstApplicable ? ($data['gst_rate'] ?? $locked->gst_rate) : null;
            $cessApplicable = $gstApplicable && (array_key_exists('cess_applicable', $data) ? (bool) $data['cess_applicable'] : (bool) $locked->cess_applicable);
            $cessRate = $cessApplicable ? ($data['cess_rate'] ?? $locked->cess_rate) : null;

            $newStatus = $data['status'] ?? $locked->status;
            $newMatStatus = ($newStatus === 'Inactive') ? Material::STATUS_INACTIVE : Material::STATUS_FINALIZED;

            $catPurchase = $category ? (bool) $category->purchase_applicable : true;
            $catConsume = $category ? (bool) $category->production_consumption_applicable : true;
            $catOutput = $category ? (bool) $category->production_output_applicable : false;
            $catInventory = $category ? (bool) $category->inventory_applicable : true;
            $catSales = $category ? (bool) $category->sales_applicable : false;
            $catQc = $category ? (bool) $category->qc_applicable : true;

            $locked->update([
                'name'                              => trim((string) ($data['name'] ?? $locked->name)),
                'category_id'                       => $category?->id ?? $locked->category_id,
                'description'                       => $data['description'] ?? $locked->description,
                'specification'                     => $data['specification'] ?? $locked->specification,
                'material_type'                     => $data['material_type'] ?? $locked->material_type,
                'grade'                             => $data['grade'] ?? $locked->grade,
                'purchase_applicable'               => $catPurchase && (array_key_exists('purchase_applicable', $data) ? (bool) $data['purchase_applicable'] : (bool) $locked->purchase_applicable),
                'production_consumption_applicable' => $catConsume && (array_key_exists('production_consumption_applicable', $data) ? (bool) $data['production_consumption_applicable'] : (bool) $locked->production_consumption_applicable),
                'production_output_applicable'      => $catOutput && (array_key_exists('production_output_applicable', $data) ? (bool) $data['production_output_applicable'] : (bool) $locked->production_output_applicable),
                'inventory_applicable'              => $hasDeps ? $locked->inventory_applicable : ($catInventory && (array_key_exists('inventory_applicable', $data) ? (bool) $data['inventory_applicable'] : (bool) $locked->inventory_applicable)),
                'sales_applicable'                  => $catSales && (array_key_exists('sales_applicable', $data) ? (bool) $data['sales_applicable'] : (bool) $locked->sales_applicable),
                'reusable_recoverable'              => array_key_exists('reusable_recoverable', $data) ? (bool) $data['reusable_recoverable'] : $locked->reusable_recoverable,
                'qc_required'                       => $hasDeps ? $locked->qc_required : ($catQc && (array_key_exists('qc_required', $data) ? (bool) $data['qc_required'] : (bool) $locked->qc_required)),
                'is_hazardous'                      => array_key_exists('is_hazardous', $data) ? (bool) $data['is_hazardous'] : $locked->is_hazardous,
                'shelf_life_applicable'             => $shelfLifeApplicable,
                'shelf_life_days'                   => $shelfLifeDays,
                'shelf_life'                        => $shelfLifeDays,
                'storage_condition'                 => $data['storage_condition'] ?? $locked->storage_condition,
                'hsn_code'                          => $data['hsn_code'] ?? $locked->hsn_code,
                'gst_applicable'                    => $gstApplicable,
                'gst_rate'                          => $gstRate,
                'cess_applicable'                   => $cessApplicable,
                'cess_rate'                         => $cessRate,
                'gst_effective_from'                => $gstApplicable ? ($data['gst_effective_from'] ?? $locked->gst_effective_from) : null,
                'min_stock'                         => $data['min_stock'] ?? $locked->min_stock ?? 0,
                'reorder_level'                     => $data['reorder_level'] ?? $locked->reorder_level ?? 0,
                'max_stock_level'                   => $data['max_stock_level'] ?? $locked->max_stock_level,
                'remarks'                           => $data['remarks'] ?? $locked->remarks,
                'status'                            => $newStatus,
                'material_status'                   => $newMatStatus,
                'updated_by'                        => $user?->id,
            ]);

            $fresh = $locked->fresh();
            $this->logFieldDiffs($fresh, $old, $fresh->toArray(), 'Update', $user);
            AuditService::log('masters', $locked->material_code, 'update', $old, $fresh->toArray(), 'Updated material');

            return $fresh;
        });
    }

    protected function persistMaterialAttributes(array $data, ?Material $existing, string $materialStatus, ?User $user): Material
    {
        $category = MaterialCategory::findOrFail($data['category_id']);
        if ((!$existing || (int) $existing->category_id !== (int) $category->id) && $category->status !== 'Active') {
            throw ValidationException::withMessages([
                'category_id' => ['Selected Material Category must be Active.'],
            ]);
        }

        $uom = Uom::findOrFail($data['base_uom_id']);
        if ((!$existing || (int) $existing->base_uom_id !== (int) $uom->id) && $uom->status !== 'Active') {
            throw ValidationException::withMessages([
                'base_uom_id' => ['Selected UOM must be Active.'],
            ]);
        }

        $code = trim((string) ($data['material_code'] ?? ($existing?->material_code ?? '')));
        if ($code === '') {
            $code = $this->generateUniqueMaterialCode();
        }

        $name = trim((string) $data['name']);
        $ignoreId = $existing?->id;
        $dupErrors = [];

        if (Material::whereRaw('LOWER(TRIM(material_code)) = ?', [mb_strtolower($code)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $dupErrors['material_code'] = ['The Material Code has already been taken.'];
        }
        if (Material::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $dupErrors['name'] = ['The Material Name has already been taken.'];
        }
        if (!empty($dupErrors)) {
            throw ValidationException::withMessages($dupErrors);
        }

        $shelfLifeApplicable = (bool) ($data['shelf_life_applicable'] ?? false);
        $shelfLifeDays = $shelfLifeApplicable
            ? (($data['shelf_life_days'] ?? $data['shelf_life'] ?? null) ? (int) ($data['shelf_life_days'] ?? $data['shelf_life']) : null)
            : null;

        $gstApplicable = (bool) ($data['gst_applicable'] ?? false);
        $gstRate = $gstApplicable && isset($data['gst_rate']) && $data['gst_rate'] !== '' ? (float) $data['gst_rate'] : null;
        $cessApplicable = $gstApplicable && (bool) ($data['cess_applicable'] ?? false);
        $cessRate = $cessApplicable && isset($data['cess_rate']) && $data['cess_rate'] !== '' ? (float) $data['cess_rate'] : null;

        $invApplicable = (bool) $category->inventory_applicable && (array_key_exists('inventory_applicable', $data)
            ? (bool) $data['inventory_applicable']
            : (bool) $category->inventory_applicable);

        $qcRequired = $category->qc_applicable
            ? (array_key_exists('qc_required', $data) ? (bool) $data['qc_required'] : (bool) $category->qc_applicable)
            : false;

        $attrs = [
            'material_code'                     => $code,
            'name'                              => $name,
            'material_category'                 => $data['material_category'] ?? ($existing?->material_category ?: 'Raw'),
            'category_id'                       => $category->id,
            'description'                       => $data['description'] ?? null,
            'specification'                     => $data['specification'] ?? null,
            'material_type'                     => $data['material_type'] ?? 'Solid',
            'grade'                             => $data['grade'] ?? null,
            'base_uom_id'                       => $uom->id,
            'alternate_uom_id'                  => $data['alternate_uom_id'] ?? null,
            'conversion_factor'                 => $data['conversion_factor'] ?? null,
            'purchase_applicable'               => (bool) $category->purchase_applicable && (array_key_exists('purchase_applicable', $data) ? (bool) $data['purchase_applicable'] : (bool) $category->purchase_applicable),
            'production_consumption_applicable' => (bool) $category->production_consumption_applicable && (array_key_exists('production_consumption_applicable', $data) ? (bool) $data['production_consumption_applicable'] : (bool) $category->production_consumption_applicable),
            'production_output_applicable'      => (bool) $category->production_output_applicable && (array_key_exists('production_output_applicable', $data) ? (bool) $data['production_output_applicable'] : (bool) $category->production_output_applicable),
            'inventory_applicable'              => $invApplicable,
            'sales_applicable'                  => (bool) $category->sales_applicable && (array_key_exists('sales_applicable', $data) ? (bool) $data['sales_applicable'] : (bool) $category->sales_applicable),
            'reusable_recoverable'              => (bool) ($data['reusable_recoverable'] ?? false),
            'qc_required'                       => $qcRequired,
            'lot_tracking'                      => array_key_exists('lot_tracking', $data) ? (bool) $data['lot_tracking'] : $invApplicable,
            'is_hazardous'                      => (bool) ($data['is_hazardous'] ?? false),
            'shelf_life_applicable'             => $shelfLifeApplicable,
            'shelf_life_days'                   => $shelfLifeDays,
            'shelf_life'                        => $shelfLifeDays,
            'storage_condition'                 => $data['storage_condition'] ?? null,
            'hsn_code'                          => isset($data['hsn_code']) && trim((string) $data['hsn_code']) !== '' ? trim((string) $data['hsn_code']) : null,
            'gst_applicable'                    => $gstApplicable,
            'gst_rate'                          => $gstRate,
            'cess_applicable'                   => $cessApplicable,
            'cess_rate'                         => $cessRate,
            'gst_effective_from'                => $gstApplicable ? ($data['gst_effective_from'] ?? null) : null,
            'min_stock'                         => $data['min_stock'] ?? 0,
            'reorder_level'                     => $data['reorder_level'] ?? 0,
            'max_stock_level'                   => $data['max_stock_level'] ?? null,
            'remarks'                           => $data['remarks'] ?? null,
            'material_status'                   => $materialStatus,
            'status'                            => $materialStatus === Material::STATUS_FINALIZED ? 'Active' : 'Inactive',
            'initial_stock_available'           => $invApplicable && (bool) ($data['initial_stock_available'] ?? false),
            'updated_by'                        => $user?->id,
        ];

        if ($existing) {
            $existing->update($attrs);
            return $existing->fresh();
        }

        $attrs['created_by'] = $user?->id;
        return Material::create($attrs);
    }

    protected function persistDraftInitialStock(Material $material, array $data, ?User $user): void
    {
        if (!$material->inventory_applicable || !$material->initial_stock_available) {
            $existingInit = $material->initialStock()->where('posting_status', 'Not Posted')->first();
            if ($existingInit) {
                $existingInit->details()->delete();
                $existingInit->delete();
            }
            return;
        }

        $rows = array_values(array_filter((array) ($data['initial_stock_rows'] ?? []), function ($row) {
            return is_array($row) && (
                !empty($row['warehouse_id']) ||
                !empty($row['quantity']) ||
                !empty($row['lot_number'])
            );
        }));

        if (empty($rows) && isset($data['initial_stock_quantity']) && (float) $data['initial_stock_quantity'] > 0) {
            $defaultWh = Warehouse::where('status', 'Active')
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
            if ($defaultWh) {
                $defaultLocId = $defaultWh->supportsDetailedLocationTracking()
                    ? StorageLocation::where('warehouse_id', $defaultWh->id)
                        ->where('status', 'Active')
                        ->where('allow_inventory_storage', true)
                        ->orderBy('id')
                        ->value('id')
                    : null;
                $rows[] = [
                    'lot_number'          => 'INIT-' . ($material->material_code ?: $material->id),
                    'warehouse_id'        => $defaultWh->id,
                    'storage_location_id' => $defaultLocId,
                    'quantity'            => (float) $data['initial_stock_quantity'],
                    'qc_status'           => $material->qc_required ? 'QC Pending' : 'Released',
                ];
            }
        }

        $totalQty = 0.0;
        foreach ($rows as $row) {
            $totalQty += (float) ($row['quantity'] ?? 0);
        }

        $initialStock = MaterialInitialStock::updateOrCreate(
            ['material_id' => $material->id],
            [
                'initial_stock_date'     => $data['initial_stock_date'] ?? now()->toDateString(),
                'total_initial_quantity' => round($totalQty, 4),
                'uom_id'                 => $material->base_uom_id,
                'posting_status'         => 'Not Posted',
                'source_type'            => 'OPENING_STOCK',
                'remarks'                => $data['initial_stock_remarks'] ?? null,
                'created_by'             => $user?->id,
            ]
        );

        $initialStock->details()->delete();

        foreach ($rows as $row) {
            if (empty($row['warehouse_id'])) {
                continue;
            }
            $mfgDate = !empty($row['manufacturing_date']) ? $row['manufacturing_date'] : null;
            $expiryDate = !empty($row['expiry_date']) ? $row['expiry_date'] : null;
            if (!$expiryDate && $mfgDate && $material->shelf_life_applicable && (int) $material->shelf_life_days > 0) {
                $expiryDate = Carbon::parse($mfgDate)->addDays((int) $material->shelf_life_days)->toDateString();
            }

            MaterialInitialStockDetail::create([
                'initial_stock_id'    => $initialStock->id,
                'lot_number'          => isset($row['lot_number']) && trim((string) $row['lot_number']) !== '' ? trim((string) $row['lot_number']) : null,
                'external_lot_number' => isset($row['external_lot_number']) && trim((string) $row['external_lot_number']) !== '' ? trim((string) $row['external_lot_number']) : null,
                'lot_creation_date'   => !empty($row['lot_creation_date']) ? $row['lot_creation_date'] : ($data['initial_stock_date'] ?? now()->toDateString()),
                'manufacturing_date'  => $mfgDate,
                'expiry_date'         => $expiryDate,
                'warehouse_id'        => (int) $row['warehouse_id'],
                'storage_location_id' => !empty($row['storage_location_id']) ? (int) $row['storage_location_id'] : null,
                'quantity'            => (float) ($row['quantity'] ?? 0),
                'uom_id'              => $material->base_uom_id,
                'qc_status'           => !empty($row['qc_status']) ? $row['qc_status'] : null,
                'remarks'             => $row['remarks'] ?? null,
            ]);
        }
    }

    protected function validateForFinalization(Material $material): void
    {
        $errors = [];

        if (trim((string) $material->name) === '') {
            $errors['name'] = ['Material Name is required for finalization.'];
        }
        if (trim((string) $material->material_code) === '') {
            $errors['material_code'] = ['Material Code is required for finalization.'];
        }
        if (!$material->category || $material->category->status !== 'Active') {
            $errors['category_id'] = ['A valid Active Material Category is required for finalization.'];
        }
        if (!$material->baseUom || $material->baseUom->status !== 'Active') {
            $errors['base_uom_id'] = ['A valid Active UOM is required for finalization.'];
        }
        if ($material->shelf_life_applicable && (!(int) $material->shelf_life_days || (int) $material->shelf_life_days < 1)) {
            $errors['shelf_life_days'] = ['Shelf Life (Days) is required when Shelf Life Applicable is enabled.'];
        }
        if ($material->gst_applicable && ($material->gst_rate === null || (float) $material->gst_rate < 0 || (float) $material->gst_rate > 100)) {
            $errors['gst_rate'] = ['A valid non-negative GST Rate (%) is required when GST Applicable is Yes.'];
        }
        if ($material->cess_applicable && ($material->cess_rate === null || (float) $material->cess_rate < 0 || (float) $material->cess_rate > 100)) {
            $errors['cess_rate'] = ['A valid non-negative Cess Rate (%) is required when Cess Applicable is Yes.'];
        }
        if ($material->max_stock_level !== null && (float) $material->max_stock_level < (float) ($material->min_stock ?? 0)) {
            $errors['max_stock_level'] = ['Maximum Stock Level must be greater than or equal to Minimum Stock Level.'];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    protected function postInitialStockAtomically(Material $material, MaterialInitialStock $initialStock, ?User $user): void
    {
        $errors = [];
        if (!$initialStock->initial_stock_date) {
            $errors['initial_stock_date'] = ['Initial Stock Date is required.'];
        }

        $uom = $material->baseUom;
        $seenRowKeys = [];
        $totalPostedQty = 0.0;

        foreach ($initialStock->details as $idx => $detail) {
            $rowKeyPrefix = "initial_stock_rows.{$idx}";
            $qty = (float) $detail->quantity;

            if ($qty <= 0) {
                $errors["{$rowKeyPrefix}.quantity"] = ['Initial Quantity must be greater than zero.'];
            } else {
                UomDecimalPrecision::check($detail->quantity, $uom, function ($msg) use (&$errors, $rowKeyPrefix) {
                    $errors["{$rowKeyPrefix}.quantity"] = [$msg];
                });
            }

            $warehouse = Warehouse::find($detail->warehouse_id);
            if (!$warehouse || $warehouse->status !== 'Active') {
                $errors["{$rowKeyPrefix}.warehouse_id"] = ['Selected Warehouse is inactive or does not exist.'];
                continue;
            }

            $detailedTracking = $warehouse->supportsDetailedLocationTracking();
            $locationId = $detail->storage_location_id;

            if ($detailedTracking) {
                if (!$locationId) {
                    $errors["{$rowKeyPrefix}.storage_location_id"] = ["Storage Location is mandatory for warehouse '{$warehouse->name}' because Detailed Location Tracking is enabled."];
                } else {
                    $loc = StorageLocation::find($locationId);
                    $hasInvFlag = Schema::hasColumn('storage_locations', 'is_inventory_storage');
                    if (!$loc || (int) $loc->warehouse_id !== (int) $warehouse->id || $loc->status !== 'Active') {
                        $errors["{$rowKeyPrefix}.storage_location_id"] = ['Selected Storage Location must be Active and belong to the selected Warehouse.'];
                    } elseif ($hasInvFlag && !$loc->is_inventory_storage) {
                        $errors["{$rowKeyPrefix}.storage_location_id"] = ['Selected Storage Location is not configured for inventory storage.'];
                    }
                }
            } else {
                $locationId = null;
            }

            $lotNumber = trim((string) ($detail->lot_number ?? ''));
            if ($material->lot_tracking && $lotNumber === '') {
                $errors["{$rowKeyPrefix}.lot_number"] = ['Lot Number is mandatory when Lot Tracking is enabled.'];
            }
            if ($lotNumber !== '') {
                // Prevent reusing an existing lot number belonging to a different material
                $otherMatLot = StockLot::where('lot_number', $lotNumber)
                    ->where(function ($q) use ($material) {
                        $q->whereNull('material_id')->orWhere('material_id', '!=', $material->id);
                    })
                    ->exists();
                if ($otherMatLot) {
                    $errors["{$rowKeyPrefix}.lot_number"] = ["Lot Number '{$lotNumber}' already exists for another item."];
                }

                $dupComboKey = mb_strtolower($lotNumber) . '|' . $warehouse->id . '|' . ($locationId ?? '0');
                if (isset($seenRowKeys[$dupComboKey])) {
                    $errors["{$rowKeyPrefix}.lot_number"] = ["Duplicate allocation row for Lot '{$lotNumber}' in the same warehouse and location."];
                }
                $seenRowKeys[$dupComboKey] = true;
            }

            if ($material->qc_required) {
                if (empty($detail->qc_status) || !in_array($detail->qc_status, Material::QC_STATUSES, true)) {
                    $errors["{$rowKeyPrefix}.qc_status"] = ['QC Status must be explicitly selected (QC Pending, QC Hold, or QC Approved) when QC Applicable is enabled.'];
                }
            }

            if ($material->shelf_life_applicable && !$detail->expiry_date) {
                $errors["{$rowKeyPrefix}.expiry_date"] = ['Expiry Date is required when Shelf Life Applicable is enabled.'];
            }

            $totalPostedQty += $qty;
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $txDate = Carbon::parse($initialStock->initial_stock_date)->startOfDay();

        foreach ($initialStock->details as $detail) {
            $warehouse = Warehouse::findOrFail($detail->warehouse_id);
            $locationId = $warehouse->supportsDetailedLocationTracking() ? $detail->storage_location_id : null;
            $lotNumber = trim((string) ($detail->lot_number ?? ''));
            if ($lotNumber === '') {
                $lotNumber = $this->generateUniqueLotNumber();
            }

            $qcStatus = $material->qc_required
                ? $detail->qc_status
                : 'QC Approved';

            $qty = (float) $detail->quantity;
            $isEligibleAvailable = (!$material->qc_required || in_array($qcStatus, ['QC Approved', 'Released'], true));
            $availableQty = $isEligibleAvailable ? $qty : 0.0;

            $stockLot = $this->stockService->inward([
                'lot_number'          => $lotNumber,
                'external_lot_number' => $detail->external_lot_number,
                'material_id'         => $material->id,
                'warehouse_id'        => $warehouse->id,
                'storage_location_id' => $locationId,
                'quantity'            => $qty,
                'available_qty'       => $availableQty,
                'unit_cost'           => 0,
                'qc_status'           => $qcStatus,
                'mfg_date'            => $detail->manufacturing_date?->toDateString(),
                'expiry_date'         => $detail->expiry_date?->toDateString(),
                'transaction_type'    => 'OPENING_STOCK',
                'source_type'         => 'OPENING_STOCK',
                'source_reference_id' => $initialStock->id,
                'transaction_date'    => $txDate,
                'reference_type'      => 'MaterialInitialStock',
                'reference_id'        => $initialStock->id,
                'reference_no'        => 'INIT-' . $material->material_code,
                'remarks'             => $detail->remarks ?: $initialStock->remarks ?: "Initial Opening Stock on Material Finalization ({$material->material_code})",
            ]);

            $detail->update([
                'lot_id'              => $stockLot->id,
                'lot_number'          => $stockLot->lot_number,
                'storage_location_id' => $locationId,
                'qc_status'           => $qcStatus,
            ]);
        }

        $initialStock->update([
            'total_initial_quantity'          => round($totalPostedQty, 4),
            'posting_status'                  => 'Posted',
            'source_type'                     => 'OPENING_STOCK',
            'inventory_transaction_reference' => 'OPENING_STOCK-MAT-' . $material->id,
            'posted_at'                       => now(),
        ]);

        AuditService::log(
            'inventory',
            'OPENING_STOCK-MAT-' . $material->id,
            'opening_stock_post',
            null,
            $initialStock->fresh('details')->toArray(),
            "Posted initial stock ({$totalPostedQty}) on finalization of material {$material->material_code}"
        );
    }

    public function recordAudit(Material $material, string $actionType, ?string $fieldName, ?string $oldValue, ?string $newValue, ?User $user = null): void
    {
        MaterialAuditLog::create([
            'material_id'  => $material->id,
            'action_type'  => $actionType,
            'field_name'   => $fieldName,
            'old_value'    => $oldValue,
            'new_value'    => $newValue,
            'performed_by' => $user?->id,
            'performed_at' => now(),
        ]);
    }

    protected function logFieldDiffs(Material $material, array $old, array $new, string $actionType, ?User $user): void
    {
        $tracked = [
            'name', 'category_id', 'description', 'specification', 'material_type',
            'purchase_applicable', 'production_consumption_applicable', 'production_output_applicable',
            'inventory_applicable', 'sales_applicable', 'reusable_recoverable', 'qc_required',
            'shelf_life_applicable', 'shelf_life_days', 'storage_condition', 'hsn_code',
            'gst_applicable', 'gst_rate', 'cess_applicable', 'cess_rate', 'gst_effective_from',
            'min_stock', 'reorder_level', 'max_stock_level', 'remarks', 'status', 'material_status',
        ];
        foreach ($tracked as $field) {
            $ov = $old[$field] ?? null;
            $nv = $new[$field] ?? null;
            if ((string) $ov !== (string) $nv) {
                $this->recordAudit($material, $actionType, $field, $ov === null ? null : (string) $ov, $nv === null ? null : (string) $nv, $user);
            }
        }
    }

    protected function generateUniqueMaterialCode(): string
    {
        do {
            $code = substr($this->docService->generate('MAT'), 0, 30);
        } while (Material::withTrashed()->whereRaw('LOWER(material_code) = ?', [mb_strtolower($code)])->exists());

        return $code;
    }

    protected function generateUniqueLotNumber(): string
    {
        do {
            $lotNo = $this->docService->generate('LOT');
        } while (StockLot::where('lot_number', $lotNo)->exists());

        return $lotNo;
    }
}
