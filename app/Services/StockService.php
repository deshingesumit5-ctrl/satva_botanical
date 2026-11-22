<?php

namespace App\Services;

use App\Models\InventoryAuditLog;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionDetail;
use App\Models\Material;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\SystemSetting;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockService
{
    protected DocumentNumberService $docService;

    public function __construct(DocumentNumberService $docService)
    {
        $this->docService = $docService;
    }

    /**
     * Central validation for Warehouse + Detailed Location Tracking + Optional Capacity.
     */
    public function validateWarehouseAndLocation(
        int $warehouseId,
        ?int $storageLocationId,
        ?float $inwardQty = null
    ): ?StorageLocation {
        $warehouse = Warehouse::find($warehouseId);
        if (!$warehouse || $warehouse->status !== 'Active') {
            throw new RuntimeException('Selected Warehouse is inactive or does not exist.');
        }

        if ($warehouse->supportsDetailedLocationTracking()) {
            if (!$storageLocationId) {
                throw new RuntimeException("Storage Location is mandatory for Warehouse '{$warehouse->name}' because Detailed Location Tracking is enabled.");
            }
            $location = StorageLocation::find($storageLocationId);
            if (!$location || (int) $location->warehouse_id !== $warehouse->id) {
                throw new RuntimeException('Selected Storage Location does not belong to the selected Warehouse.');
            }
            if ($location->status !== 'Active') {
                throw new RuntimeException("Storage Location '{$location->location_code}' is Inactive.");
            }
            if (!$location->is_inventory_storage) {
                throw new RuntimeException("Storage Location '{$location->location_code}' is not configured to allow inventory storage.");
            }

            if ($inwardQty !== null && $inwardQty > 0 && $location->capacity !== null && (float) $location->capacity > 0) {
                $occupiedQty = (float) StockLot::where('storage_location_id', $location->id)
                    ->selectRaw('COALESCE(SUM(available_qty + reserved_qty), 0) as total_qty')
                    ->value('total_qty');
                if (($occupiedQty + $inwardQty) > (float) $location->capacity) {
                    throw new RuntimeException("Capacity exceeded for Storage Location '{$location->location_code}' (Capacity: {$location->capacity}, Current: {$occupiedQty}, Incoming: {$inwardQty}).");
                }
            }

            return $location;
        }

        return null;
    }

    /**
     * Post an inward stock movement (Opening Stock, Purchase GRN, Production Output, etc.).
     */
    public function inward(array $data): StockLot
    {
        return DB::transaction(function () use ($data) {
            $qty = (float) ($data['quantity'] ?? 0);
            if ($qty <= 0) {
                throw new RuntimeException('Inward quantity must be greater than zero.');
            }

            $idempotencyKey = $data['idempotency_key'] ?? null;
            if ($idempotencyKey) {
                $dupTx = InventoryTransaction::where('idempotency_key', $idempotencyKey)->first();
                if ($dupTx) {
                    throw new RuntimeException("Duplicate inventory posting blocked (reference: {$dupTx->transaction_number}).");
                }
            }

            if (!empty($data['material_id']) && ($data['source_type'] ?? null) !== 'OPENING_STOCK') {
                $material = Material::find($data['material_id']);
                if ($material && $material->isDraft()) {
                    throw new RuntimeException("Draft Material '{$material->name}' cannot receive operational stock.");
                }
            }

            $warehouseId = (int) $data['warehouse_id'];
            $validatedLocation = $this->validateWarehouseAndLocation(
                $warehouseId,
                isset($data['storage_location_id']) ? (int) $data['storage_location_id'] : null,
                $qty
            );
            $effectiveLocationId = $validatedLocation?->id;

            $lotNumber = $data['lot_number'] ?? $this->docService->generate('Stock Lot Number');
            $qcStatus = $data['qc_status'] ?? 'QC Approved';

            $lot = StockLot::create([
                'lot_number'          => $lotNumber,
                'external_lot_number' => $data['external_lot_number'] ?? null,
                'material_id'         => $data['material_id'] ?? null,
                'product_id'          => $data['product_id'] ?? null,
                'warehouse_id'        => $warehouseId,
                'storage_location_id' => $effectiveLocationId,
                'supplier_id'         => $data['supplier_id'] ?? null,
                'grn_id'              => $data['grn_id'] ?? null,
                'grn_item_id'         => $data['grn_item_id'] ?? null,
                'source_type'         => $data['source_type'] ?? null,
                'source_reference_id' => $data['source_reference_id'] ?? null,
                'received_qty'        => $qty,
                'reserved_qty'        => 0,
                'consumed_qty'        => 0,
                'returned_qty'        => 0,
                'available_qty'       => $data['available_qty'] ?? $qty,
                'unit_cost'           => $data['unit_cost'] ?? 0,
                'qc_status'           => $qcStatus,
                'mfg_date'            => $data['mfg_date'] ?? null,
                'expiry_date'         => $data['expiry_date'] ?? null,
                'status'              => 'Active',
            ]);

            $sourceType = $data['source_type'] ?? (!empty($data['grn_id']) ? 'PURCHASE_GRN' : 'STOCK_INWARD');
            $tx = $this->recordInventoryTransaction($sourceType, 'Inward', [
                'warehouse_id'         => $warehouseId,
                'source_document_type' => $data['reference_type'] ?? null,
                'source_document_id'   => $data['reference_id'] ?? null,
                'source_document_no'   => $data['reference_no'] ?? null,
                'transaction_date'     => $data['transaction_date'] ?? now(),
                'idempotency_key'      => $idempotencyKey,
                'remarks'              => $data['remarks'] ?? null,
                'created_by'           => $data['created_by'] ?? Auth::id(),
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $warehouseId,
                'storage_location_id' => $effectiveLocationId,
                'transaction_type'    => 'Inward',
                'inward_quantity'     => $qty,
                'outward_quantity'    => 0,
                'uom_id'              => $lot->material?->base_uom_id ?? $lot->product?->base_uom_id,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            $balanceQuery = StockLot::where('warehouse_id', $lot->warehouse_id);
            if ($lot->material_id) {
                $balanceQuery->where('material_id', $lot->material_id);
            } elseif ($lot->product_id) {
                $balanceQuery->where('product_id', $lot->product_id);
            }
            $currentBalance = $balanceQuery->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => $data['transaction_date'] ?? now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => $data['transaction_type'] ?? 'GRN Inward',
                'source_type'         => $sourceType,
                'inward_qty'          => $qty,
                'outward_qty'         => 0,
                'balance_qty'         => $currentBalance,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $effectiveLocationId,
                'reference_type'      => $data['reference_type'] ?? null,
                'reference_id'        => $data['reference_id'] ?? null,
                'reference_no'        => $data['reference_no'] ?? $tx->transaction_number,
                'remarks'             => $data['remarks'] ?? null,
                'created_by'          => $data['created_by'] ?? Auth::id(),
            ]);

            return $lot;
        });
    }

    /**
     * Reserve/allocate stock from a lot. Validates available stock.
     */
    public function allocate(int $stockLotId, float $qty, string $referenceNo, ?int $batchId = null): StockLot
    {
        return DB::transaction(function () use ($stockLotId, $qty, $referenceNo, $batchId) {
            $lot = StockLot::where('id', $stockLotId)->lockForUpdate()->firstOrFail();
            $this->validateLotEligible($lot, $qty);

            $lot->available_qty = (float) $lot->available_qty - $qty;
            $lot->reserved_qty = (float) $lot->reserved_qty + $qty;
            $lot->save();

            $tx = $this->recordInventoryTransaction('RESERVATION', 'Allocation', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => 'Batch',
                'source_document_id'   => $batchId,
                'source_document_no'   => $referenceNo,
                'remarks'              => "Allocated {$qty} for {$referenceNo}",
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Allocation',
                'inward_quantity'     => 0,
                'outward_quantity'    => 0,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => 'Material Allocation',
                'source_type'         => 'RESERVATION',
                'inward_qty'          => 0,
                'outward_qty'         => 0,
                'balance_qty'         => $lot->available_qty,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'reference_type'      => 'Batch',
                'reference_id'        => $batchId,
                'reference_no'        => $referenceNo,
                'remarks'             => "Allocated {$qty} for batch {$referenceNo}",
                'created_by'          => Auth::id(),
            ]);

            return $lot;
        });
    }

    public function formatQty(float $qty): string
    {
        $formatted = number_format($qty, 4, '.', '');
        return rtrim(rtrim($formatted, '0'), '.') ?: '0';
    }

    public function validateLotAvailableForConsumption(StockLot $lot, float $qty, ?int $expectedMaterialId = null): void
    {
        $this->validateLotEligible($lot, $qty, $expectedMaterialId);
    }

    protected function validateLotEligible(StockLot $lot, float $qty, ?int $expectedMaterialId = null): void
    {
        if ($qty <= 0) {
            throw new RuntimeException('Quantity must be greater than zero.');
        }
        if ($expectedMaterialId !== null && (int) $lot->material_id !== $expectedMaterialId) {
            throw new RuntimeException("Selected lot {$lot->lot_number} does not belong to the required material.");
        }
        if ($lot->status !== 'Active') {
            throw new RuntimeException("Lot {$lot->lot_number} is not available (status: {$lot->status}).");
        }
        if ($lot->qc_status === 'QC Rejected') {
            throw new RuntimeException("QC-rejected lot {$lot->lot_number} cannot be allocated.");
        }
        if ($lot->qc_status === 'QC Hold') {
            throw new RuntimeException("Lot {$lot->lot_number} is currently in QC Hold and cannot be allocated.");
        }
        if ($lot->qc_status === 'QC Pending' || $lot->qc_status === 'Pending') {
            throw new RuntimeException("Lot {$lot->lot_number} is QC Pending and not eligible for outward issue.");
        }
        if ($lot->expiry_date && Carbon::parse($lot->expiry_date)->lt(Carbon::today())) {
            throw new RuntimeException("Expired lot {$lot->lot_number} (expired on {$lot->expiry_date->format('d-m-Y')}) cannot be allocated.");
        }
        if ((float) $lot->available_qty < $qty) {
            $lot->loadMissing('material.baseUom', 'product.baseUom');
            $uom = $lot->material?->baseUom ?? $lot->product?->baseUom;
            $uomLabel = $uom?->symbol ?: ($uom?->uom_code ? strtolower($uom->uom_code) : '');
            $availStr = $this->formatQty((float) $lot->available_qty);
            $suffix = $uomLabel !== '' ? " {$uomLabel}" : '';
            throw new RuntimeException("Insufficient stock. Available quantity: {$availStr}{$suffix}.");
        }
    }

    public function consume(
        int $stockLotId,
        float $qty,
        string $referenceNo,
        ?int $batchId = null,
        bool $fromReserved = true,
        ?string $customRemarks = null,
        ?int $expectedMaterialId = null
    ): StockLot {
        return $this->consumeWithLedger(
            $stockLotId,
            $qty,
            $referenceNo,
            $batchId,
            $fromReserved,
            $customRemarks,
            $expectedMaterialId
        )['lot'];
    }

    public function consumeWithLedger(
        int $stockLotId,
        float $qty,
        string $referenceNo,
        ?int $batchId = null,
        bool $fromReserved = true,
        ?string $customRemarks = null,
        ?int $expectedMaterialId = null
    ): array {
        return DB::transaction(function () use ($stockLotId, $qty, $referenceNo, $batchId, $fromReserved, $customRemarks, $expectedMaterialId) {
            $lot = StockLot::where('id', $stockLotId)->lockForUpdate()->firstOrFail();

            if ($fromReserved) {
                if ((float) $lot->reserved_qty < $qty) {
                    throw new RuntimeException("Cannot consume {$qty}. Only {$lot->reserved_qty} reserved in lot {$lot->lot_number}.");
                }
                $lot->reserved_qty = (float) $lot->reserved_qty - $qty;
            } else {
                $this->validateLotEligible($lot, $qty, $expectedMaterialId);
                $lot->available_qty = (float) $lot->available_qty - $qty;
            }

            $lot->consumed_qty = (float) $lot->consumed_qty + $qty;
            if ($lot->available_qty <= 0 && $lot->reserved_qty <= 0) {
                $lot->status = 'Exhausted';
            }
            $lot->save();

            $tx = $this->recordInventoryTransaction('PRODUCTION_CONSUMPTION', 'Outward', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => 'Batch',
                'source_document_id'   => $batchId,
                'source_document_no'   => $referenceNo,
                'remarks'              => $customRemarks ?? "Consumed {$qty} in {$referenceNo}",
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Outward',
                'inward_quantity'     => 0,
                'outward_quantity'    => $qty,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            $currentBalance = StockLot::where('material_id', $lot->material_id)
                ->where('warehouse_id', $lot->warehouse_id)
                ->sum('available_qty');

            $ledger = StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => 'Material Consumption',
                'source_type'         => 'PRODUCTION_CONSUMPTION',
                'inward_qty'          => 0,
                'outward_qty'         => $qty,
                'balance_qty'         => $currentBalance,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'reference_type'      => 'Batch',
                'reference_id'        => $batchId,
                'reference_no'        => $referenceNo,
                'remarks'             => $customRemarks ?? "Consumed {$qty} in batch {$referenceNo}",
                'created_by'          => Auth::id() ?? 1,
            ]);

            return ['lot' => $lot, 'ledger' => $ledger];
        });
    }

    public function returnStock(int $stockLotId, float $qty, string $referenceNo, ?int $batchId = null): StockLot
    {
        return DB::transaction(function () use ($stockLotId, $qty, $referenceNo, $batchId) {
            if ($qty <= 0) {
                throw new RuntimeException('Return quantity must be greater than zero.');
            }
            $lot = StockLot::where('id', $stockLotId)->lockForUpdate()->firstOrFail();

            $lot->available_qty = (float) $lot->available_qty + $qty;
            $lot->returned_qty = (float) $lot->returned_qty + $qty;
            if ($lot->status === 'Exhausted') {
                $lot->status = 'Active';
            }
            $lot->save();

            $tx = $this->recordInventoryTransaction('STOCK_RETURN', 'Inward', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => 'Batch',
                'source_document_id'   => $batchId,
                'source_document_no'   => $referenceNo,
                'remarks'              => "Returned {$qty} from batch {$referenceNo}",
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Inward',
                'inward_quantity'     => $qty,
                'outward_quantity'    => 0,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            $currentBalance = StockLot::where('material_id', $lot->material_id)
                ->where('warehouse_id', $lot->warehouse_id)
                ->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => 'Material Return',
                'source_type'         => 'STOCK_RETURN',
                'inward_qty'          => $qty,
                'outward_qty'         => 0,
                'balance_qty'         => $currentBalance,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'reference_type'      => 'Batch',
                'reference_id'        => $batchId,
                'reference_no'        => $referenceNo,
                'remarks'             => "Returned {$qty} from batch {$referenceNo}",
                'created_by'          => Auth::id(),
            ]);

            return $lot;
        });
    }

    public function adjust(int $stockLotId, string $type, float $qty, string $reason, int $userId): StockLot
    {
        return DB::transaction(function () use ($stockLotId, $type, $qty, $reason, $userId) {
            if ($qty <= 0) {
                throw new RuntimeException('Adjustment quantity must be greater than zero.');
            }
            $lot = StockLot::where('id', $stockLotId)->lockForUpdate()->firstOrFail();

            if ($type === 'Subtract') {
                if ((float) $lot->available_qty < $qty) {
                    throw new RuntimeException("Cannot subtract {$qty}. Only {$lot->available_qty} available in lot {$lot->lot_number}.");
                }
                $lot->available_qty = (float) $lot->available_qty - $qty;
                $inward = 0;
                $outward = $qty;
            } else {
                $lot->available_qty = (float) $lot->available_qty + $qty;
                $inward = $qty;
                $outward = 0;
            }

            if ($lot->available_qty <= 0 && $lot->reserved_qty <= 0) {
                $lot->status = 'Exhausted';
            } else {
                $lot->status = 'Active';
            }
            $lot->save();

            $tx = $this->recordInventoryTransaction('STOCK_ADJUSTMENT', 'Adjustment', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => 'Adjustment',
                'remarks'              => "Adjustment ({$type}): {$reason}",
                'created_by'           => $userId,
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Adjustment',
                'inward_quantity'     => $inward,
                'outward_quantity'    => $outward,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            $currentBalance = StockLot::where('material_id', $lot->material_id)
                ->where('warehouse_id', $lot->warehouse_id)
                ->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => 'Stock Adjustment',
                'source_type'         => 'STOCK_ADJUSTMENT',
                'inward_qty'          => $inward,
                'outward_qty'         => $outward,
                'balance_qty'         => $currentBalance,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'reference_type'      => 'Adjustment',
                'remarks'             => "Adjustment ({$type}): {$reason}",
                'created_by'          => $userId,
            ]);

            AuditService::log('Inventory', 'Stock Adjustment', "Lot: {$lot->lot_number}", null, [
                'type'          => $type,
                'qty'           => $qty,
                'reason'        => $reason,
                'new_available' => $lot->available_qty,
            ], $reason);

            return $lot;
        });
    }

    /**
     * Atomic transfer supporting both same-warehouse location-to-location and inter-warehouse transfers.
     */
    public function transfer(int $sourceLotId, int $destWarehouseId, ?int $destLocationId, float $qty, string $reason, int $userId): array
    {
        return DB::transaction(function () use ($sourceLotId, $destWarehouseId, $destLocationId, $qty, $reason, $userId) {
            if ($qty <= 0) {
                throw new RuntimeException('Transfer quantity must be greater than zero.');
            }

            $sourceLot = StockLot::where('id', $sourceLotId)->lockForUpdate()->firstOrFail();

            if ((float) $sourceLot->available_qty < $qty) {
                throw new RuntimeException("Cannot transfer {$qty}. Only {$sourceLot->available_qty} available in lot {$sourceLot->lot_number}.");
            }

            $destLoc = $this->validateWarehouseAndLocation($destWarehouseId, $destLocationId, $qty);
            $effectiveDestLocId = $destLoc?->id;

            if ((int) $sourceLot->warehouse_id === $destWarehouseId && (int) ($sourceLot->storage_location_id ?? 0) === (int) ($effectiveDestLocId ?? 0)) {
                throw new RuntimeException('Destination Warehouse and Storage Location must differ from the source.');
            }

            // Deduct from source lot
            $sourceLot->available_qty = (float) $sourceLot->available_qty - $qty;
            if ($sourceLot->available_qty <= 0 && $sourceLot->reserved_qty <= 0) {
                $sourceLot->status = 'Exhausted';
            }
            $sourceLot->save();

            // Merge into existing lot row in destination warehouse+location if same lot_number exists, else split new lot row keeping same lot_number
            $destLot = StockLot::where('warehouse_id', $destWarehouseId)
                ->when($effectiveDestLocId, fn ($q) => $q->where('storage_location_id', $effectiveDestLocId), fn ($q) => $q->whereNull('storage_location_id'))
                ->where('lot_number', $sourceLot->lot_number)
                ->where('material_id', $sourceLot->material_id)
                ->where('product_id', $sourceLot->product_id)
                ->where('id', '!=', $sourceLot->id)
                ->lockForUpdate()
                ->first();

            if ($destLot) {
                $destLot->received_qty = (float) $destLot->received_qty + $qty;
                $destLot->available_qty = (float) $destLot->available_qty + $qty;
                $destLot->status = 'Active';
                $destLot->save();
            } else {
                $destLot = StockLot::create([
                    'lot_number'          => $sourceLot->lot_number,
                    'external_lot_number' => $sourceLot->external_lot_number,
                    'material_id'         => $sourceLot->material_id,
                    'product_id'          => $sourceLot->product_id,
                    'warehouse_id'        => $destWarehouseId,
                    'storage_location_id' => $effectiveDestLocId,
                    'supplier_id'         => $sourceLot->supplier_id,
                    'grn_id'              => $sourceLot->grn_id,
                    'grn_item_id'         => $sourceLot->grn_item_id,
                    'source_type'         => $sourceLot->source_type ?: 'STOCK_TRANSFER',
                    'source_reference_id' => $sourceLot->source_reference_id,
                    'received_qty'        => $qty,
                    'reserved_qty'        => 0,
                    'consumed_qty'        => 0,
                    'returned_qty'        => 0,
                    'available_qty'       => $qty,
                    'unit_cost'           => $sourceLot->unit_cost,
                    'qc_status'           => $sourceLot->qc_status,
                    'mfg_date'            => $sourceLot->mfg_date,
                    'expiry_date'         => $sourceLot->expiry_date,
                    'status'              => 'Active',
                ]);
            }

            $tx = $this->recordInventoryTransaction('STOCK_TRANSFER', 'Transfer', [
                'warehouse_id'         => $sourceLot->warehouse_id,
                'source_document_type' => 'Transfer',
                'remarks'              => $reason,
                'created_by'           => $userId,
            ], [
                [
                    'material_id'         => $sourceLot->material_id,
                    'product_id'          => $sourceLot->product_id,
                    'stock_lot_id'        => $sourceLot->id,
                    'warehouse_id'        => $sourceLot->warehouse_id,
                    'storage_location_id' => $sourceLot->storage_location_id,
                    'transaction_type'    => 'Transfer Out',
                    'inward_quantity'     => 0,
                    'outward_quantity'    => $qty,
                ],
                [
                    'material_id'         => $destLot->material_id,
                    'product_id'          => $destLot->product_id,
                    'stock_lot_id'        => $destLot->id,
                    'warehouse_id'        => $destWarehouseId,
                    'storage_location_id' => $effectiveDestLocId,
                    'transaction_type'    => 'Transfer In',
                    'inward_quantity'     => $qty,
                    'outward_quantity'    => 0,
                ],
            ]);

            $this->syncLocationBalance($sourceLot, $tx->id);
            $this->syncLocationBalance($destLot, $tx->id);

            $sourceBalance = StockLot::where('material_id', $sourceLot->material_id)
                ->where('product_id', $sourceLot->product_id)
                ->where('warehouse_id', $sourceLot->warehouse_id)
                ->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $sourceLot->material_id,
                'product_id'          => $sourceLot->product_id,
                'stock_lot_id'        => $sourceLot->id,
                'transaction_type'    => 'Stock Transfer Out',
                'source_type'         => 'STOCK_TRANSFER',
                'inward_qty'          => 0,
                'outward_qty'         => $qty,
                'balance_qty'         => $sourceBalance,
                'unit_cost'           => $sourceLot->unit_cost,
                'total_cost'          => $qty * (float) $sourceLot->unit_cost,
                'warehouse_id'        => $sourceLot->warehouse_id,
                'storage_location_id' => $sourceLot->storage_location_id,
                'reference_type'      => 'Transfer',
                'reference_no'        => $tx->transaction_number,
                'remarks'             => "Transfer out to WH #{$destWarehouseId}: {$reason}",
                'created_by'          => $userId,
            ]);

            $destBalance = StockLot::where('material_id', $destLot->material_id)
                ->where('product_id', $destLot->product_id)
                ->where('warehouse_id', $destWarehouseId)
                ->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $destLot->material_id,
                'product_id'          => $destLot->product_id,
                'stock_lot_id'        => $destLot->id,
                'transaction_type'    => 'Stock Transfer In',
                'source_type'         => 'STOCK_TRANSFER',
                'inward_qty'          => $qty,
                'outward_qty'         => 0,
                'balance_qty'         => $destBalance,
                'unit_cost'           => $destLot->unit_cost,
                'total_cost'          => $qty * (float) $destLot->unit_cost,
                'warehouse_id'        => $destWarehouseId,
                'storage_location_id' => $effectiveDestLocId,
                'reference_type'      => 'Transfer',
                'reference_no'        => $tx->transaction_number,
                'remarks'             => "Transfer in from WH #{$sourceLot->warehouse_id}: {$reason}",
                'created_by'          => $userId,
            ]);

            AuditService::log('Inventory', 'Stock Transfer', "Lot: {$sourceLot->lot_number}", null, [
                'from_wh'  => $sourceLot->warehouse_id,
                'from_loc' => $sourceLot->storage_location_id,
                'to_wh'    => $destWarehouseId,
                'to_loc'   => $effectiveDestLocId,
                'qty'      => $qty,
                'reason'   => $reason,
            ], $reason);

            return ['source' => $sourceLot, 'destination' => $destLot, 'transaction' => $tx];
        });
    }

    public function dispatch(int $stockLotId, float $qty, string $dispatchNo, int $dispatchId): StockLot
    {
        return DB::transaction(function () use ($stockLotId, $qty, $dispatchNo, $dispatchId) {
            $lot = StockLot::where('id', $stockLotId)->lockForUpdate()->firstOrFail();

            if ($lot->qc_status === 'QC Rejected') {
                throw new RuntimeException("QC-rejected lot {$lot->lot_number} cannot be sold or dispatched.");
            }
            if ((float) $lot->available_qty < $qty) {
                throw new RuntimeException("Sale above available stock blocked: Requested {$qty}, available {$lot->available_qty} in lot {$lot->lot_number}.");
            }

            $lot->available_qty = (float) $lot->available_qty - $qty;
            if ($lot->available_qty <= 0 && $lot->reserved_qty <= 0) {
                $lot->status = 'Exhausted';
            }
            $lot->save();

            $tx = $this->recordInventoryTransaction('SALES_DISPATCH', 'Outward', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => 'Dispatch',
                'source_document_id'   => $dispatchId,
                'source_document_no'   => $dispatchNo,
                'remarks'              => "Dispatched {$qty} on {$dispatchNo}",
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Outward',
                'inward_quantity'     => 0,
                'outward_quantity'    => $qty,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            $currentBalance = StockLot::where('material_id', $lot->material_id)
                ->where('product_id', $lot->product_id)
                ->where('warehouse_id', $lot->warehouse_id)
                ->sum('available_qty');

            StockLedger::create([
                'transaction_date'    => now(),
                'transaction_number'  => $this->docService->generate('Stock Ledger Entry'),
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'transaction_type'    => 'Sales Dispatch',
                'source_type'         => 'SALES_DISPATCH',
                'inward_qty'          => 0,
                'outward_qty'         => $qty,
                'balance_qty'         => $currentBalance,
                'unit_cost'           => $lot->unit_cost,
                'total_cost'          => $qty * (float) $lot->unit_cost,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'reference_type'      => 'Dispatch',
                'reference_id'        => $dispatchId,
                'reference_no'        => $dispatchNo,
                'remarks'             => "Dispatched {$qty} on {$dispatchNo}",
                'created_by'          => Auth::id(),
            ]);

            return $lot;
        });
    }

    /**
     * Create an optional Inventory Reservation for Production or Sales without reducing Physical Qty.
     */
    public function createReservation(array $data): InventoryReservation
    {
        return DB::transaction(function () use ($data) {
            $qty = (float) $data['quantity'];
            $lot = StockLot::where('id', $data['stock_lot_id'])->lockForUpdate()->firstOrFail();
            $this->validateLotEligible($lot, $qty, $data['material_id'] ?? null);

            $lot->available_qty = (float) $lot->available_qty - $qty;
            $lot->reserved_qty = (float) $lot->reserved_qty + $qty;
            $lot->save();

            $reservation = InventoryReservation::create([
                'reservation_code'   => InventoryReservation::generateNextCode(),
                'source_type'        => $data['source_type'] ?? 'Production',
                'source_document_id' => $data['source_document_id'] ?? null,
                'source_document_no' => $data['source_document_no'] ?? null,
                'material_id'        => $lot->material_id,
                'product_id'         => $lot->product_id,
                'stock_lot_id'       => $lot->id,
                'warehouse_id'       => $lot->warehouse_id,
                'storage_location_id'=> $lot->storage_location_id,
                'reserved_quantity'  => $qty,
                'consumed_quantity'  => 0,
                'released_quantity'  => 0,
                'status'             => 'Active',
                'created_by'         => $data['created_by'] ?? Auth::id(),
            ]);

            $tx = $this->recordInventoryTransaction('RESERVATION', 'Reserve', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => $reservation->source_type,
                'source_document_id'   => $reservation->id,
                'source_document_no'   => $reservation->reservation_code,
                'remarks'              => "Reserved {$qty} against {$reservation->reservation_code}",
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Reserve',
                'inward_quantity'     => 0,
                'outward_quantity'    => 0,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            return $reservation;
        });
    }

    public function consumeReservation(int $reservationId, float $qty, string $referenceNo = '', ?int $userId = null): InventoryReservation
    {
        return DB::transaction(function () use ($reservationId, $qty, $referenceNo, $userId) {
            $res = InventoryReservation::where('id', $reservationId)->lockForUpdate()->firstOrFail();
            if ($qty <= 0 || $qty > $res->remaining_reserved) {
                throw new RuntimeException("Consume quantity {$qty} exceeds remaining reserved quantity ({$res->remaining_reserved}).");
            }

            $res->consumed_quantity = (float) $res->consumed_quantity + $qty;
            $res->status = $res->remaining_reserved <= 0 ? 'Consumed' : 'Partially Consumed';
            $res->save();

            $this->consumeWithLedger(
                $res->stock_lot_id,
                $qty,
                $referenceNo ?: $res->reservation_code,
                $res->source_document_id,
                true,
                "Consumed reservation {$res->reservation_code}",
                $res->material_id
            );

            return $res->fresh();
        });
    }

    public function releaseReservation(int $reservationId, ?float $qty = null, string $reason = 'Released', ?int $userId = null): InventoryReservation
    {
        return DB::transaction(function () use ($reservationId, $qty, $reason, $userId) {
            $res = InventoryReservation::where('id', $reservationId)->lockForUpdate()->firstOrFail();
            $remaining = $res->remaining_reserved;
            $releaseQty = $qty === null ? $remaining : (float) $qty;

            if ($releaseQty <= 0 || $releaseQty > $remaining) {
                throw new RuntimeException("Release quantity {$releaseQty} exceeds remaining reserved quantity ({$remaining}).");
            }

            $lot = StockLot::where('id', $res->stock_lot_id)->lockForUpdate()->firstOrFail();
            $lot->reserved_qty = max(0.0, (float) $lot->reserved_qty - $releaseQty);
            $lot->available_qty = (float) $lot->available_qty + $releaseQty;
            $lot->save();

            $res->released_quantity = (float) $res->released_quantity + $releaseQty;
            $res->status = $res->remaining_reserved <= 0 ? 'Released' : 'Partially Consumed';
            $res->save();

            $tx = $this->recordInventoryTransaction('RESERVATION_RELEASE', 'Release', [
                'warehouse_id'         => $lot->warehouse_id,
                'source_document_type' => $res->source_type,
                'source_document_id'   => $res->id,
                'source_document_no'   => $res->reservation_code,
                'remarks'              => "Released {$releaseQty}: {$reason}",
                'created_by'           => $userId ?? Auth::id(),
            ], [[
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'stock_lot_id'        => $lot->id,
                'warehouse_id'        => $lot->warehouse_id,
                'storage_location_id' => $lot->storage_location_id,
                'transaction_type'    => 'Release',
                'inward_quantity'     => 0,
                'outward_quantity'    => 0,
            ]]);

            $this->syncLocationBalance($lot, $tx->id);

            return $res->fresh();
        });
    }

    /**
     * Suggest eligible lots ordered by FIFO or FEFO without forcing selection.
     */
    public function suggestLotsFifoFefo(int $materialId, string $mode = 'FEFO', ?int $warehouseId = null): Collection
    {
        $today = Carbon::today()->toDateString();
        $query = StockLot::with(['warehouse', 'storageLocation'])
            ->where('material_id', $materialId)
            ->where('status', 'Active')
            ->where('available_qty', '>', 0)
            ->whereNotIn('qc_status', ['QC Pending', 'Pending', 'QC Hold', 'Hold', 'QC Rejected', 'Rejected'])
            ->where(function ($q) use ($today) {
                $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today);
            })
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId));

        if (strtoupper($mode) === 'FIFO') {
            $query->orderBy('created_at')->orderBy('id');
        } else {
            // FEFO: lots with earliest expiry date first; lots without expiry date last
            $query->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('expiry_date')
                ->orderBy('created_at');
        }

        return $query->get();
    }

    public function updateLotQcStatus(int $lotId, string $newQcStatus, string $reason = 'QC Update', ?int $userId = null): StockLot
    {
        return DB::transaction(function () use ($lotId, $newQcStatus, $reason, $userId) {
            $lot = StockLot::where('id', $lotId)->lockForUpdate()->firstOrFail();
            $oldQc = $lot->qc_status;
            $lot->qc_status = $newQcStatus;
            $lot->save();

            $this->syncLocationBalance($lot);

            InventoryAuditLog::create([
                'inventory_transaction_id' => null,
                'action_type'              => 'QC_STATUS_CHANGE',
                'old_value'                => json_encode(['lot_id' => $lot->id, 'qc_status' => $oldQc]),
                'new_value'                => json_encode(['lot_id' => $lot->id, 'qc_status' => $newQcStatus]),
                'reason'                   => $reason,
                'performed_by'             => $userId ?? Auth::id(),
                'performed_at'             => now(),
            ]);

            return $lot;
        });
    }

    public function reverseTransaction(int $transactionId, string $reason, ?int $userId = null): InventoryTransaction
    {
        return DB::transaction(function () use ($transactionId, $reason, $userId) {
            $orig = InventoryTransaction::with('details')->lockForUpdate()->findOrFail($transactionId);
            if ($orig->status === 'Reversed') {
                throw new RuntimeException("Transaction {$orig->transaction_number} is already reversed.");
            }

            $revDetails = [];
            foreach ($orig->details as $d) {
                $lot = StockLot::where('id', $d->stock_lot_id)->lockForUpdate()->first();
                if ($lot) {
                    $delta = (float) $d->outward_quantity - (float) $d->inward_quantity;
                    if (($lot->available_qty + $delta) < 0) {
                        throw new RuntimeException("Reversal blocked: reversing lot {$lot->lot_number} would create negative inventory.");
                    }
                    $lot->available_qty = (float) $lot->available_qty + $delta;
                    if ($lot->available_qty <= 0 && $lot->reserved_qty <= 0) {
                        $lot->status = 'Exhausted';
                    } else {
                        $lot->status = 'Active';
                    }
                    $lot->save();
                }

                $revDetails[] = [
                    'material_id'         => $d->material_id,
                    'product_id'          => $d->product_id,
                    'stock_lot_id'        => $d->stock_lot_id,
                    'warehouse_id'        => $d->warehouse_id,
                    'storage_location_id' => $d->storage_location_id,
                    'transaction_type'    => 'Reversal',
                    'inward_quantity'     => (float) $d->outward_quantity,
                    'outward_quantity'    => (float) $d->inward_quantity,
                    'uom_id'              => $d->uom_id,
                ];
            }

            $revTx = $this->recordInventoryTransaction('STOCK_REVERSAL', 'Reversal', [
                'warehouse_id'         => $orig->warehouse_id,
                'source_document_type' => 'InventoryTransaction',
                'source_document_id'   => $orig->id,
                'source_document_no'   => $orig->transaction_number,
                'remarks'              => "Reversal of {$orig->transaction_number}: {$reason}",
                'created_by'           => $userId ?? Auth::id(),
            ], $revDetails);

            $orig->update(['status' => 'Reversed', 'reversed_transaction_id' => $revTx->id]);

            foreach ($orig->details as $d) {
                if ($d->stock_lot_id && ($lot = StockLot::find($d->stock_lot_id))) {
                    $this->syncLocationBalance($lot, $revTx->id);
                }
            }

            return $revTx;
        });
    }

    public function syncLocationBalance(StockLot $lot, ?int $txId = null, ?float $explicitPhysicalQty = null): void
    {
        $itemKey = $lot->material_id ? ('M-' . $lot->material_id) : ('P-' . ($lot->product_id ?? 0));
        $locKey = (int) ($lot->storage_location_id ?? 0);
        $avail = (float) $lot->available_qty;
        $resv = (float) $lot->reserved_qty;
        if ($explicitPhysicalQty !== null) {
            $phys = round($explicitPhysicalQty, 4);
        } elseif ($avail > 0 || in_array($lot->qc_status, ['QC Approved', 'Released'], true)) {
            $phys = round($avail + $resv, 4);
        } else {
            $phys = max(round($avail + $resv, 4), round((float) $lot->received_qty - (float) $lot->consumed_qty, 4));
        }

        InventoryLocationBalance::updateOrCreate(
            [
                'item_key'     => $itemKey,
                'stock_lot_id' => $lot->id,
                'warehouse_id' => $lot->warehouse_id,
                'location_key' => $locKey,
            ],
            [
                'material_id'         => $lot->material_id,
                'product_id'          => $lot->product_id,
                'storage_location_id' => $lot->storage_location_id,
                'physical_quantity'   => $phys,
                'reserved_quantity'   => $resv,
                'available_quantity'  => $avail,
                'qc_status'           => $lot->qc_status ?? 'QC Approved',
                'last_transaction_id' => $txId,
            ]
        );
    }

    protected function recordInventoryTransaction(string $sourceType, string $actionType, array $header, array $details): InventoryTransaction
    {
        $txNo = $this->generateTransactionNumber();
        $userId = $header['created_by'] ?? Auth::id();

        $tx = InventoryTransaction::create([
            'transaction_number'      => $txNo,
            'transaction_source_type' => $sourceType,
            'source_document_type'    => $header['source_document_type'] ?? null,
            'source_document_id'      => $header['source_document_id'] ?? null,
            'source_document_no'      => $header['source_document_no'] ?? null,
            'transaction_date'        => $header['transaction_date'] ?? now(),
            'warehouse_id'            => $header['warehouse_id'] ?? null,
            'status'                  => 'Posted',
            'idempotency_key'         => $header['idempotency_key'] ?? null,
            'remarks'                 => $header['remarks'] ?? null,
            'created_by'              => $userId,
            'posted_by'               => $userId,
            'posted_at'               => now(),
        ]);

        foreach ($details as $d) {
            InventoryTransactionDetail::create([
                'inventory_transaction_id' => $tx->id,
                'material_id'              => $d['material_id'] ?? null,
                'product_id'               => $d['product_id'] ?? null,
                'stock_lot_id'             => $d['stock_lot_id'] ?? null,
                'warehouse_id'             => $d['warehouse_id'],
                'storage_location_id'      => $d['storage_location_id'] ?? null,
                'transaction_type'         => $d['transaction_type'] ?? $actionType,
                'inward_quantity'          => $d['inward_quantity'] ?? 0,
                'outward_quantity'         => $d['outward_quantity'] ?? 0,
                'uom_id'                   => $d['uom_id'] ?? null,
                'remarks'                  => $d['remarks'] ?? null,
            ]);
        }

        InventoryAuditLog::create([
            'inventory_transaction_id' => $tx->id,
            'action_type'              => strtoupper($actionType),
            'new_value'                => json_encode([
                'transaction_number' => $txNo,
                'source_type'        => $sourceType,
                'details_count'      => count($details),
            ]),
            'reason'       => $header['remarks'] ?? $sourceType,
            'performed_by' => $userId,
            'performed_at' => now(),
        ]);

        return $tx;
    }

    protected function generateTransactionNumber(): string
    {
        $seq = InventoryTransaction::count() + 1;
        do {
            $no = 'ITX-' . now()->format('Ymd') . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            $exists = InventoryTransaction::where('transaction_number', $no)->exists();
            $seq++;
        } while ($exists);

        return $no;
    }

    public function getLotValuationCost(int $stockLotId): float
    {
        $lot = StockLot::find($stockLotId);
        if (!$lot) {
            return 0.0;
        }

        $method = SystemSetting::getVal('inventory_valuation_method', 'Weighted Average');
        if ($method === 'FIFO') {
            return (float) $lot->unit_cost;
        }

        $query = StockLot::where('warehouse_id', $lot->warehouse_id);
        if ($lot->material_id) {
            $query->where('material_id', $lot->material_id);
        } else {
            $query->where('product_id', $lot->product_id);
        }

        $lots = $query->where('available_qty', '>', 0)->get();
        $totalQty = $lots->sum('available_qty');
        if ($totalQty <= 0) {
            return (float) $lot->unit_cost;
        }

        $totalValue = $lots->sum(fn ($l) => (float) $l->available_qty * (float) $l->unit_cost);
        return round($totalValue / $totalQty, 2);
    }
}
