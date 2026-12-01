<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\Grn;
use App\Models\GrnItem;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QcRequest;
use App\Models\StorageLocation;
use App\Models\Supplier;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GrnController extends Controller
{
    protected DocumentNumberService $docService;
    protected StockService $stockService;

    public function __construct(DocumentNumberService $docService, StockService $stockService)
    {
        $this->docService = $docService;
        $this->stockService = $stockService;
    }

    public function index(Request $request)
    {
        $query = Grn::with(['supplier', 'plant', 'warehouse', 'purchaseOrder', 'items.material']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('grn_number', "%{$search}%")
                  ->orWhereLike('invoice_number', "%{$search}%")
                  ->orWhereLike('remarks', "%{$search}%")
                  ->orWhereHas('supplier', function ($sq) use ($search) {
                      $sq->whereLike('name', "%{$search}%");
                  });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $grns = $query->latest()->paginate(10)->withQueryString();

        return view('purchase.grn.index', compact('grns'));
    }

    public function create()
    {
        $suppliers = Supplier::where('status', 'Active')->orderBy('name')->get();
        $plants = Plant::where('status', 'Active')->get();
        $warehouses = Warehouse::where('status', 'Active')->whereIn('type', ['Raw Material', 'Chemical'])->get();
        $locations = StorageLocation::where('status', 'Active')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with(['category', 'baseUom'])
            ->where('status', 'Active')
            ->orderBy('name')
            ->get()
            ->filter(fn($m) => $eligibility->canPurchase($m))
            ->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $approvedPos = PurchaseOrder::where('status', 'Approved')->with('items.material')->get();

        return view('purchase.grn.create', compact('suppliers', 'plants', 'warehouses', 'locations', 'materials', 'uoms', 'approvedPos'));
    }

    public function createFromPo(PurchaseOrder $order)
    {
        $order->load(['supplier', 'plant', 'items.material.baseUom', 'items.uom']);
        $warehouses = Warehouse::where('status', 'Active')->whereIn('type', ['Raw Material', 'Chemical'])->get();
        $locations = StorageLocation::where('status', 'Active')->get();

        return view('purchase.grn.from-po', compact('order', 'warehouses', 'locations'));
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'supplier_id' => 'nullable|exists:suppliers,id',
            'plant_id' => 'nullable|exists:plants,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'purchase_order_id' => 'nullable|exists:purchase_orders,id',
            'grn_date' => 'nullable|date',
            'receipt_date' => 'nullable|date',
            'invoice_number' => 'nullable|string|max:50',
            'invoice_date' => 'nullable|date',
            'vehicle_number' => 'nullable|string|max:30',
            'gate_pass_number' => 'nullable|string|max:50',
            'remarks' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.received_qty' => 'nullable|numeric|min:0.001',
            'items.*.received_quantity' => 'nullable|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.storage_location_id' => 'nullable|exists:storage_locations,id',
            'items.*.supplier_lot_number' => 'nullable|string|max:50',
            'items.*.vendor_lot_number' => 'nullable|string|max:50',
            'items.*.mfg_date' => 'nullable|date',
            'items.*.expiry_date' => 'nullable|date|after_or_equal:items.*.mfg_date',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.purchase_order_item_id' => 'nullable|exists:purchase_order_items,id',
            'items.*.po_item_id' => 'nullable|exists:purchase_order_items,id',
        ]);
        $validator->after(function ($v) use ($request) {
            $items = (array) $request->input('items', []);
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'received_qty', 'uom_id');
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'received_quantity', 'uom_id');
            if (!$request->filled('purchase_order_id')) {
                $eligibility = app(\App\Services\EligibilityService::class);
                $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
                foreach ($items as $idx => $row) {
                    if (!empty($row['po_item_id']) || !empty($row['purchase_order_item_id'])) {
                        continue;
                    }
                    $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                    if ($mat && !$eligibility->canPurchase($mat)) {
                        $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase / GRN.");
                    }
                }
            }
        });
        $validated = $validator->validate();

        $grnNumber = $this->docService->generate('GRN');

        $grn = DB::transaction(function () use ($validated, $grnNumber) {
            $hasQcPending = false;
            $poId = $validated['purchase_order_id'] ?? null;
            if (!$poId && !empty($validated['items'][0]['po_item_id'])) {
                $firstPoItem = PurchaseOrderItem::find($validated['items'][0]['po_item_id']);
                $poId = $firstPoItem?->purchase_order_id;
            }
            $po = $poId ? PurchaseOrder::find($poId) : null;
            $supplierId = $validated['supplier_id'] ?? $po?->supplier_id;
            $receiptDate = $validated['grn_date'] ?? $validated['receipt_date'] ?? now()->toDateString();

            $remarksParts = array_filter([
                $validated['remarks'] ?? null,
                !empty($validated['vehicle_number']) ? "Vehicle: {$validated['vehicle_number']}" : null,
                !empty($validated['gate_pass_number']) ? "Gate Pass: {$validated['gate_pass_number']}" : null,
            ]);

            $grnRecord = Grn::create([
                'grn_number' => $grnNumber,
                'purchase_order_id' => $poId,
                'supplier_id' => $supplierId,
                'receipt_date' => $receiptDate,
                'warehouse_id' => $validated['warehouse_id'],
                'invoice_number' => $validated['invoice_number'] ?? null,
                'invoice_date' => $validated['invoice_date'] ?? $receiptDate,
                'qc_status' => 'Pending',
                'status' => 'Received',
                'remarks' => $remarksParts ? implode(' | ', $remarksParts) : null,
                'received_by' => Auth::id(),
            ]);

            foreach ($validated['items'] as $item) {
                $receivedQty = (float) ($item['received_qty'] ?? $item['received_quantity'] ?? 0);
                if ($receivedQty <= 0) {
                    continue;
                }

                $material = Material::with('category')->findOrFail($item['material_id']);
                $eligibility = app(\App\Services\EligibilityService::class);
                $isInventory = $eligibility->isInventoryItem($material);
                $requiresQc = $eligibility->qcRequiredForMaterial($material);
                if ($requiresQc) {
                    $hasQcPending = true;
                }

                $qcStatus = $requiresQc ? 'QC Hold' : 'QC Approved';
                $availableQty = $requiresQc ? 0 : $receivedQty;

                $lotNumber = $isInventory ? $this->docService->generate('LOT') : ('NON-INV-' . date('YmdHis') . '-' . $material->id);
                $poItemId = $item['purchase_order_item_id'] ?? $item['po_item_id'] ?? null;
                $poItem = $poItemId ? PurchaseOrderItem::find($poItemId) : null;
                $unitCost = (float) ($item['unit_cost'] ?? $poItem?->rate ?? $material->standard_cost ?? 0);
                $vendorLot = $item['supplier_lot_number'] ?? $item['vendor_lot_number'] ?? null;

                $grnItem = GrnItem::create([
                    'grn_id' => $grnRecord->id,
                    'purchase_order_item_id' => $poItemId,
                    'material_id' => $material->id,
                    'po_qty' => $poItem?->quantity ?? 0,
                    'received_qty' => $receivedQty,
                    'accepted_qty' => $requiresQc ? 0 : $receivedQty,
                    'rejected_qty' => 0,
                    'shortage_excess' => 0,
                    'lot_number' => $lotNumber,
                    'mfg_date' => $item['mfg_date'] ?? null,
                    'expiry_date' => $item['expiry_date'] ?? null,
                    'warehouse_id' => $validated['warehouse_id'],
                    'qc_required' => $requiresQc,
                    'qc_status' => $qcStatus,
                    'rate' => $unitCost,
                    'remarks' => $vendorLot,
                ]);

                // Non-inventory materials (inventory_applicable = false) do not post stock lots or ledger entries.
                if ($isInventory) {
                    $this->stockService->inward([
                        'lot_number' => $lotNumber,
                        'material_id' => $material->id,
                        'warehouse_id' => $validated['warehouse_id'],
                        'storage_location_id' => $item['storage_location_id'] ?? null,
                        'supplier_id' => $supplierId,
                        'grn_id' => $grnRecord->id,
                        'grn_item_id' => $grnItem->id,
                        'quantity' => $receivedQty,
                        'available_qty' => $availableQty,
                        'unit_cost' => $unitCost,
                        'qc_status' => $qcStatus,
                        'mfg_date' => $item['mfg_date'] ?? null,
                        'expiry_date' => $item['expiry_date'] ?? null,
                        'transaction_type' => 'GRN Inward',
                        'reference_type' => 'GRN',
                        'reference_id' => $grnRecord->id,
                        'reference_no' => $grnRecord->grn_number,
                        'remarks' => "GRN: {$grnRecord->grn_number}",
                    ]);
                }

                // Update PO Item received qty if linked
                if ($poItem) {
                    $poItem->received_qty = (float) $poItem->received_qty + $receivedQty;
                    $poItem->save();
                }
            }

            if ($hasQcPending) {
                $grnRecord->qc_status = 'QC Hold';
                $grnRecord->save();
            } else {
                $grnRecord->qc_status = 'QC Approved';
                $grnRecord->status = 'Completed';
                $grnRecord->save();
            }

            if ($po) {
                $po->load('items');
                $allReceived = $po->items->every(fn ($i) => (float) $i->received_qty >= (float) $i->quantity);
                $po->status = $allReceived ? 'Fully Received' : 'Partially Received';
                $po->save();
            }

            AuditService::log('purchase', $grnRecord->grn_number, 'create_grn', null, $grnRecord->toArray(), 'Goods receipt recorded');
            return $grnRecord;
        });

        return redirect()->route('purchase.grn.show', $grn->id)
            ->with('success', "GRN {$grn->grn_number} created with stock lots recorded.");
    }

    public function show(Grn $grn)
    {
        $grn->load(['supplier', 'plant', 'warehouse', 'purchaseOrder', 'items.material', 'items.uom', 'items.storageLocation', 'stockLots']);
        return view('purchase.grn.show', compact('grn'));
    }

    public function edit(Grn $grn)
    {
        if ($grn->status === 'Cancelled') {
            return redirect()->route('purchase.grn.show', $grn)
                ->with('warning', 'Cancelled GRNs cannot be edited.');
        }

        $grn->load([
            'supplier',
            'warehouse',
            'purchaseOrder.items.material.baseUom',
            'purchaseOrder.items.uom',
            'items.material.baseUom',
            'items.material.category',
            'items.stockLot.storageLocation',
        ]);

        $existingMatIds = $grn->items->pluck('material_id')->filter()->unique()->all();
        $suppliers = Supplier::where('status', 'Active')
            ->when($grn->supplier_id, fn ($q) => $q->orWhere('id', $grn->supplier_id))
            ->orderBy('name')
            ->get();

        $warehouses = Warehouse::where(function ($q) use ($grn) {
            $q->where('status', 'Active')->whereIn('type', ['Raw Material', 'Chemical']);
            if ($grn->warehouse_id) {
                $q->orWhere('id', $grn->warehouse_id);
            }
        })->orderBy('name')->get();

        $itemLots = [];
        $itemLocked = [];
        $itemMaxQty = [];
        $assignedLocationIds = [];

        foreach ($grn->items as $item) {
            $lot = $this->stockService->findGrnItemStockLot($item);
            $itemLots[$item->id] = $lot;
            $itemLocked[$item->id] = $lot ? $this->stockService->hasLotDownstreamActivity($lot) : false;
            if ($lot?->storage_location_id) {
                $assignedLocationIds[] = $lot->storage_location_id;
            }
            if ($item->purchase_order_item_id) {
                $poItem = $grn->purchaseOrder?->items->firstWhere('id', $item->purchase_order_item_id)
                    ?? PurchaseOrderItem::find($item->purchase_order_item_id);
                if ($poItem) {
                    $itemMaxQty[$item->id] = round((float) $item->received_qty + max(0.0, (float) $poItem->quantity - (float) $poItem->received_qty), 4);
                }
            }
        }

        $locations = StorageLocation::where(function ($q) use ($assignedLocationIds) {
            $q->where('status', 'Active')->where('is_inventory_storage', true);
            if (!empty($assignedLocationIds)) {
                $q->orWhereIn('id', $assignedLocationIds);
            }
        })->orderBy('location_code')->get();

        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with(['category', 'baseUom'])
            ->where(function ($q) use ($existingMatIds) {
                $q->where('status', 'Active');
                if (!empty($existingMatIds)) {
                    $q->orWhereIn('id', $existingMatIds);
                }
            })
            ->orderBy('name')
            ->get()
            ->filter(fn ($m) => in_array($m->id, $existingMatIds, true) || $eligibility->canPurchase($m))
            ->values();

        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $hasPurchaseInvoice = PurchaseInvoice::where('grn_id', $grn->id)->exists();

        return view('purchase.grn.edit', compact(
            'grn',
            'suppliers',
            'warehouses',
            'locations',
            'materials',
            'uoms',
            'itemLots',
            'itemLocked',
            'itemMaxQty',
            'hasPurchaseInvoice'
        ));
    }

    public function update(Request $request, Grn $grn)
    {
        if ($grn->status === 'Cancelled') {
            return back()->with('error', 'Cancelled GRNs cannot be updated.');
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'supplier_id' => 'nullable|exists:suppliers,id',
            'warehouse_id' => 'required|exists:warehouses,id',
            'receipt_date' => 'required|date',
            'invoice_number' => 'nullable|string|max:50',
            'invoice_date' => 'nullable|date',
            'vehicle_number' => 'nullable|string|max:30',
            'gate_pass_number' => 'nullable|string|max:50',
            'remarks' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.received_quantity' => 'required|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.storage_location_id' => 'nullable|exists:storage_locations,id',
            'items.*.vendor_lot_number' => 'nullable|string|max:50',
            'items.*.supplier_lot_number' => 'nullable|string|max:50',
            'items.*.mfg_date' => 'nullable|date',
            'items.*.expiry_date' => 'nullable|date|after_or_equal:items.*.mfg_date',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.purchase_order_item_id' => 'nullable|exists:purchase_order_items,id',
        ]);

        $validator->after(function ($v) use ($request, $grn) {
            $items = (array) $request->input('items', []);
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'received_quantity', 'uom_id');

            if (!$grn->purchase_order_id && !$request->filled('supplier_id')) {
                $v->errors()->add('supplier_id', 'Supplier is required for Direct GRN.');
            }

            if (
                !$grn->purchase_order_id
                && $request->filled('supplier_id')
                && (int) $request->input('supplier_id') !== (int) $grn->supplier_id
                && PurchaseInvoice::where('grn_id', $grn->id)->exists()
            ) {
                $v->errors()->add('supplier_id', 'Supplier cannot be changed because a Purchase Invoice is already linked to this GRN.');
            }

            $eligibility = app(\App\Services\EligibilityService::class);
            $existingMatIds = $grn->items()->pluck('material_id')->filter()->all();
            $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
            $warehouse = Warehouse::find($request->input('warehouse_id'));

            foreach ($items as $idx => $row) {
                $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                if ($mat && !$grn->purchase_order_id && !in_array($mat->id, $existingMatIds, true) && !$eligibility->canPurchase($mat)) {
                    $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase / GRN.");
                }
                if ($warehouse && $warehouse->supportsDetailedLocationTracking() && $mat && $eligibility->isInventoryItem($mat)) {
                    $locId = $row['storage_location_id'] ?? null;
                    if (!$locId) {
                        $v->errors()->add("items.{$idx}.storage_location_id", "Storage Location is mandatory for Warehouse '{$warehouse->name}'.");
                    } else {
                        $loc = StorageLocation::find($locId);
                        if (!$loc || (int) $loc->warehouse_id !== (int) $warehouse->id || !$loc->is_inventory_storage) {
                            $v->errors()->add("items.{$idx}.storage_location_id", 'Selected Storage Location does not belong to the selected Warehouse or cannot hold inventory.');
                        }
                    }
                }
            }
        });

        $validated = $validator->validate();

        try {
            DB::transaction(function () use ($validated, $grn) {
                $lockedGrn = Grn::with(['items', 'purchaseOrder'])->where('id', $grn->id)->lockForUpdate()->firstOrFail();
                $oldSnapshot = $lockedGrn->toArray();
                $oldSnapshot['items'] = $lockedGrn->items->toArray();

                $eligibility = app(\App\Services\EligibilityService::class);
                $supplierId = $lockedGrn->purchase_order_id
                    ? (int) $lockedGrn->supplier_id
                    : (int) ($validated['supplier_id'] ?? $lockedGrn->supplier_id);

                $receiptDate = $validated['receipt_date'];
                $invoiceDate = $validated['invoice_date'] ?? $receiptDate;
                $warehouseId = (int) $validated['warehouse_id'];

                $remarksParts = array_filter([
                    trim((string) ($validated['remarks'] ?? '')) ?: null,
                    !empty($validated['vehicle_number']) ? 'Vehicle: ' . trim((string) $validated['vehicle_number']) : null,
                    !empty($validated['gate_pass_number']) ? 'Gate Pass: ' . trim((string) $validated['gate_pass_number']) : null,
                ]);

                $existingItems = $lockedGrn->items->keyBy('id');
                $keptItemIds = [];

                foreach ($validated['items'] as $idx => $itemRow) {
                    $receivedQty = (float) $itemRow['received_quantity'];
                    $itemId = !empty($itemRow['id']) ? (int) $itemRow['id'] : null;
                    $vendorLot = isset($itemRow['vendor_lot_number']) ? trim((string) $itemRow['vendor_lot_number']) : (isset($itemRow['supplier_lot_number']) ? trim((string) $itemRow['supplier_lot_number']) : null);
                    $vendorLot = $vendorLot !== '' ? $vendorLot : null;
                    $storageLocId = !empty($itemRow['storage_location_id']) ? (int) $itemRow['storage_location_id'] : null;
                    $mfgDate = $itemRow['mfg_date'] ?? null;
                    $expiryDate = $itemRow['expiry_date'] ?? null;

                    if ($itemId && $existingItems->has($itemId)) {
                        /** @var GrnItem $grnItem */
                        $grnItem = $existingItems->get($itemId);
                        $keptItemIds[] = $grnItem->id;

                        $oldQty = (float) $grnItem->received_qty;
                        $newMaterialId = $lockedGrn->purchase_order_id
                            ? (int) $grnItem->material_id
                            : (int) $itemRow['material_id'];
                        $materialChanged = $newMaterialId !== (int) $grnItem->material_id;

                        $poItem = $grnItem->purchase_order_item_id
                            ? PurchaseOrderItem::where('id', $grnItem->purchase_order_item_id)->lockForUpdate()->first()
                            : null;

                        if ($poItem) {
                            $maxAllowed = round($oldQty + max(0.0, (float) $poItem->quantity - (float) $poItem->received_qty), 4);
                            if ($receivedQty > $maxAllowed + 0.0001) {
                                throw ValidationException::withMessages([
                                    "items.{$idx}.received_quantity" => ["Receiving quantity ({$receivedQty}) exceeds remaining PO ordered quantity ({$maxAllowed})."],
                                ]);
                            }
                        }

                        $unitCost = array_key_exists('unit_cost', $itemRow) && $itemRow['unit_cost'] !== null && $itemRow['unit_cost'] !== ''
                            ? (float) $itemRow['unit_cost']
                            : (float) $grnItem->rate;

                        $existingLot = $this->stockService->findGrnItemStockLot($grnItem);

                        if ($materialChanged) {
                            if ($existingLot) {
                                $this->stockService->removeGrnItemLot($existingLot, $oldQty, $lockedGrn->grn_number, $lockedGrn->id, Auth::id());
                            }

                            $material = Material::with('category')->findOrFail($newMaterialId);
                            $isInventory = $eligibility->isInventoryItem($material);
                            $requiresQc = $eligibility->qcRequiredForMaterial($material);
                            $qcStatus = $requiresQc ? 'QC Hold' : 'QC Approved';
                            $availableQty = $requiresQc ? 0 : $receivedQty;
                            $lotNumber = $isInventory ? $this->docService->generate('LOT') : ('NON-INV-' . date('YmdHis') . '-' . $material->id);
                            if (!array_key_exists('unit_cost', $itemRow) || $itemRow['unit_cost'] === null || $itemRow['unit_cost'] === '') {
                                $unitCost = (float) ($material->standard_cost ?? 0);
                            }

                            $grnItem->update([
                                'material_id' => $material->id,
                                'received_qty' => $receivedQty,
                                'accepted_qty' => $requiresQc ? 0 : $receivedQty,
                                'rejected_qty' => 0,
                                'lot_number' => $lotNumber,
                                'mfg_date' => $mfgDate,
                                'expiry_date' => $expiryDate,
                                'warehouse_id' => $warehouseId,
                                'qc_required' => $requiresQc,
                                'qc_status' => $qcStatus,
                                'rate' => $unitCost,
                                'remarks' => $vendorLot,
                            ]);

                            if ($isInventory) {
                                $this->stockService->inward([
                                    'lot_number' => $lotNumber,
                                    'external_lot_number' => $vendorLot,
                                    'material_id' => $material->id,
                                    'warehouse_id' => $warehouseId,
                                    'storage_location_id' => $storageLocId,
                                    'supplier_id' => $supplierId,
                                    'grn_id' => $lockedGrn->id,
                                    'grn_item_id' => $grnItem->id,
                                    'quantity' => $receivedQty,
                                    'available_qty' => $availableQty,
                                    'unit_cost' => $unitCost,
                                    'qc_status' => $qcStatus,
                                    'mfg_date' => $mfgDate,
                                    'expiry_date' => $expiryDate,
                                    'transaction_type' => 'GRN Inward',
                                    'reference_type' => 'GRN',
                                    'reference_id' => $lockedGrn->id,
                                    'reference_no' => $lockedGrn->grn_number,
                                    'remarks' => "GRN Edit New Material: {$lockedGrn->grn_number}",
                                ]);
                            }
                        } else {
                            if ($existingLot) {
                                if (!$existingLot->grn_id) {
                                    $existingLot->grn_id = $lockedGrn->id;
                                }
                                if (!$existingLot->grn_item_id) {
                                    $existingLot->grn_item_id = $grnItem->id;
                                }
                                if ($existingLot->isDirty()) {
                                    $existingLot->save();
                                }

                                $this->stockService->syncGrnItemStock($existingLot, [
                                    'warehouse_id' => $warehouseId,
                                    'storage_location_id' => $storageLocId,
                                    'new_received_qty' => $receivedQty,
                                    'old_received_qty' => $oldQty,
                                    'unit_cost' => $unitCost,
                                    'supplier_id' => $supplierId,
                                    'external_lot_number' => $vendorLot,
                                    'mfg_date' => $mfgDate,
                                    'expiry_date' => $expiryDate,
                                    'grn_item_id' => $grnItem->id,
                                ], $lockedGrn->grn_number, $lockedGrn->id, Auth::id());
                            } else {
                                $material = Material::with('category')->findOrFail($grnItem->material_id);
                                if ($eligibility->isInventoryItem($material)) {
                                    $isApproved = $grnItem->qc_status === 'QC Approved';
                                    $this->stockService->inward([
                                        'lot_number' => $grnItem->lot_number,
                                        'external_lot_number' => $vendorLot,
                                        'material_id' => $material->id,
                                        'warehouse_id' => $warehouseId,
                                        'storage_location_id' => $storageLocId,
                                        'supplier_id' => $supplierId,
                                        'grn_id' => $lockedGrn->id,
                                        'grn_item_id' => $grnItem->id,
                                        'quantity' => $receivedQty,
                                        'available_qty' => $isApproved ? $receivedQty : 0,
                                        'unit_cost' => $unitCost,
                                        'qc_status' => $grnItem->qc_status ?: 'QC Hold',
                                        'mfg_date' => $mfgDate,
                                        'expiry_date' => $expiryDate,
                                        'transaction_type' => 'GRN Inward',
                                        'reference_type' => 'GRN',
                                        'reference_id' => $lockedGrn->id,
                                        'reference_no' => $lockedGrn->grn_number,
                                        'remarks' => "GRN Edit Sync: {$lockedGrn->grn_number}",
                                    ]);
                                }
                            }

                            $acceptedQty = $grnItem->qc_status === 'QC Approved'
                                ? max(0.0, round($receivedQty - (float) $grnItem->rejected_qty, 4))
                                : (float) $grnItem->accepted_qty;

                            $grnItem->update([
                                'received_qty' => $receivedQty,
                                'accepted_qty' => $acceptedQty,
                                'mfg_date' => $mfgDate,
                                'expiry_date' => $expiryDate,
                                'warehouse_id' => $warehouseId,
                                'rate' => $unitCost,
                                'remarks' => $vendorLot,
                            ]);
                        }

                        if ($poItem) {
                            $poItem->received_qty = round(max(0.0, (float) $poItem->received_qty - $oldQty + $receivedQty), 4);
                            $poItem->save();
                        }
                    } else {
                        if ($lockedGrn->purchase_order_id) {
                            throw ValidationException::withMessages([
                                'items' => ['New items cannot be added to a PO-linked GRN during edit.'],
                            ]);
                        }

                        $material = Material::with('category')->findOrFail($itemRow['material_id']);
                        $isInventory = $eligibility->isInventoryItem($material);
                        $requiresQc = $eligibility->qcRequiredForMaterial($material);
                        $qcStatus = $requiresQc ? 'QC Hold' : 'QC Approved';
                        $availableQty = $requiresQc ? 0 : $receivedQty;
                        $lotNumber = $isInventory ? $this->docService->generate('LOT') : ('NON-INV-' . date('YmdHis') . '-' . $material->id);
                        $unitCost = array_key_exists('unit_cost', $itemRow) && $itemRow['unit_cost'] !== null && $itemRow['unit_cost'] !== ''
                            ? (float) $itemRow['unit_cost']
                            : (float) ($material->standard_cost ?? 0);

                        $newItem = GrnItem::create([
                            'grn_id' => $lockedGrn->id,
                            'purchase_order_item_id' => null,
                            'material_id' => $material->id,
                            'po_qty' => 0,
                            'received_qty' => $receivedQty,
                            'accepted_qty' => $requiresQc ? 0 : $receivedQty,
                            'rejected_qty' => 0,
                            'shortage_excess' => 0,
                            'lot_number' => $lotNumber,
                            'mfg_date' => $mfgDate,
                            'expiry_date' => $expiryDate,
                            'warehouse_id' => $warehouseId,
                            'qc_required' => $requiresQc,
                            'qc_status' => $qcStatus,
                            'rate' => $unitCost,
                            'remarks' => $vendorLot,
                        ]);

                        if ($isInventory) {
                            $this->stockService->inward([
                                'lot_number' => $lotNumber,
                                'external_lot_number' => $vendorLot,
                                'material_id' => $material->id,
                                'warehouse_id' => $warehouseId,
                                'storage_location_id' => $storageLocId,
                                'supplier_id' => $supplierId,
                                'grn_id' => $lockedGrn->id,
                                'grn_item_id' => $newItem->id,
                                'quantity' => $receivedQty,
                                'available_qty' => $availableQty,
                                'unit_cost' => $unitCost,
                                'qc_status' => $qcStatus,
                                'mfg_date' => $mfgDate,
                                'expiry_date' => $expiryDate,
                                'transaction_type' => 'GRN Inward',
                                'reference_type' => 'GRN',
                                'reference_id' => $lockedGrn->id,
                                'reference_no' => $lockedGrn->grn_number,
                                'remarks' => "GRN Edit Added Line: {$lockedGrn->grn_number}",
                            ]);
                        }
                    }
                }

                // Remove deleted GRN line items (Direct GRN)
                foreach ($existingItems as $oldId => $removedItem) {
                    if (in_array((int) $oldId, $keptItemIds, true)) {
                        continue;
                    }
                    if ($lockedGrn->purchase_order_id) {
                        throw ValidationException::withMessages([
                            'items' => ['PO-linked GRN line items cannot be deleted.'],
                        ]);
                    }

                    $lot = $this->stockService->findGrnItemStockLot($removedItem);
                    if ($lot) {
                        $this->stockService->removeGrnItemLot($lot, (float) $removedItem->received_qty, $lockedGrn->grn_number, $lockedGrn->id, Auth::id());
                    }
                    $removedItem->delete();
                }

                $lockedGrn->load('items');
                $hasHold = $lockedGrn->items->contains(fn ($it) => $it->qc_status === 'QC Hold');
                $allRejected = $lockedGrn->items->isNotEmpty() && $lockedGrn->items->every(fn ($it) => $it->qc_status === 'QC Rejected');

                $lockedGrn->update([
                    'supplier_id' => $supplierId,
                    'receipt_date' => $receiptDate,
                    'warehouse_id' => $warehouseId,
                    'invoice_number' => $validated['invoice_number'] ?? null,
                    'invoice_date' => $invoiceDate,
                    'qc_status' => $hasHold ? 'QC Hold' : ($allRejected ? 'QC Rejected' : 'QC Approved'),
                    'status' => $hasHold ? 'Received' : 'Completed',
                    'remarks' => $remarksParts ? implode(' | ', $remarksParts) : null,
                ]);

                if ($lockedGrn->purchase_order_id) {
                    $po = PurchaseOrder::with('items')->where('id', $lockedGrn->purchase_order_id)->lockForUpdate()->first();
                    if ($po) {
                        $allReceived = $po->items->every(fn ($i) => (float) $i->received_qty >= (float) $i->quantity);
                        $anyReceived = $po->items->some(fn ($i) => (float) $i->received_qty > 0);
                        $po->status = $allReceived ? 'Fully Received' : ($anyReceived ? 'Partially Received' : 'Approved');
                        $po->save();
                    }
                }

                $freshSnapshot = $lockedGrn->fresh('items')->toArray();
                AuditService::log('purchase', $lockedGrn->grn_number, 'update_grn', $oldSnapshot, $freshSnapshot, 'Updated GRN and synchronized inventory/PO records');
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('purchase.grn.show', $grn->id)
            ->with('success', "GRN {$grn->grn_number} updated successfully.");
    }
}
