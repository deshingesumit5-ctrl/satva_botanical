<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\StockLot;
use App\Models\StockTransfer;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use App\Services\DocumentNumberService;
use App\Services\EligibilityService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class StockTransferController extends Controller
{
    protected StockService $stockService;
    protected DocumentNumberService $docService;

    public function __construct(StockService $stockService, DocumentNumberService $docService)
    {
        $this->stockService = $stockService;
        $this->docService = $docService;
    }

    public function index(Request $request)
    {
        $query = StockTransfer::with(['fromWarehouse', 'toWarehouse', 'fromLocation', 'toLocation', 'material', 'product', 'stockLot', 'transferredByUser']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('transfer_number', "%{$search}%")
                  ->orWhereLike('reason', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'Posted') {
                $query->whereIn('status', ['Posted', 'Completed']);
            } else {
                $query->where('status', $status);
            }
        }

        $transfers = $query->latest()->paginate(10)->withQueryString();

        return view('inventory.transfers.index', compact('transfers'));
    }

    public function create()
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $eligibility = app(EligibilityService::class);
        $materials = Material::with(['baseUom', 'category'])
            ->finalized()
            ->orderBy('name')
            ->get(['id', 'material_code', 'name', 'category_id', 'inventory_applicable', 'lot_tracking', 'material_status', 'base_uom_id'])
            ->filter(fn ($m) => $eligibility->isInventoryItem($m))
            ->values();

        $nextTransferNo = $this->docService->preview('TRANSFER');
        $defaultTransferDate = now()->format('Y-m-d\TH:i');

        return view('inventory.transfers.create', compact(
            'warehouses',
            'materials',
            'nextTransferNo',
            'defaultTransferDate'
        ));
    }

    /**
     * AJAX lookup for active inventory-eligible storage locations in a destination warehouse.
     */
    public function locations(Request $request)
    {
        $warehouseId = (int) ($request->input('warehouse_id') ?: $request->input('to_warehouse_id'));
        $search = trim((string) $request->input('q'));
        $selectedId = $request->filled('selected_id') ? (int) $request->input('selected_id') : null;

        if (!$warehouseId) {
            return response()->json([
                'warehouse_id' => null,
                'detailed_location_tracking' => false,
                'total' => 0,
                'has_more' => false,
                'locations' => [],
            ]);
        }

        $warehouse = Warehouse::where('status', 'Active')->find($warehouseId);
        if (!$warehouse || !$warehouse->supportsDetailedLocationTracking()) {
            return response()->json([
                'warehouse_id' => $warehouse?->id,
                'detailed_location_tracking' => false,
                'total' => 0,
                'has_more' => false,
                'locations' => [],
            ]);
        }

        $baseQuery = StorageLocation::where('warehouse_id', $warehouse->id)
            ->where('status', 'Active')
            ->where('is_inventory_storage', true)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->whereLike('location_code', "%{$search}%")
                       ->orWhereLike('name', "%{$search}%");
                });
            });

        $total = (clone $baseQuery)->count();
        $rows = (clone $baseQuery)
            ->orderBy('location_code')
            ->limit(100)
            ->get(['id', 'warehouse_id', 'location_code', 'name', 'capacity']);

        if ($search === '' && $selectedId && !$rows->contains('id', $selectedId)) {
            $selected = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('status', 'Active')
                ->where('is_inventory_storage', true)
                ->find($selectedId, ['id', 'warehouse_id', 'location_code', 'name', 'capacity']);
            if ($selected) {
                $rows->prepend($selected);
            }
        }

        return response()->json([
            'warehouse_id' => $warehouse->id,
            'detailed_location_tracking' => true,
            'total' => $total,
            'has_more' => $total > $rows->count(),
            'locations' => $rows->map(fn ($loc) => [
                'id' => $loc->id,
                'location_code' => $loc->location_code,
                'name' => $loc->name,
                'capacity' => $loc->capacity !== null ? (float) $loc->capacity : null,
            ])->values(),
        ]);
    }

    /**
     * AJAX lookup for transfer-eligible lots in a source warehouse (optionally filtered by material & search).
     */
    public function lots(Request $request)
    {
        $warehouseId = (int) ($request->input('warehouse_id') ?: $request->input('from_warehouse_id'));
        $materialId = $request->filled('material_id') ? (int) $request->input('material_id') : null;
        $search = trim((string) $request->input('q'));
        $selectedId = $request->filled('selected_id') ? (int) $request->input('selected_id') : null;

        if (!$warehouseId) {
            return response()->json([
                'total' => 0,
                'has_more' => false,
                'total_available_qty' => 0,
                'lots' => [],
            ]);
        }

        $today = Carbon::today()->toDateString();
        $eligibility = app(EligibilityService::class);

        $baseQuery = StockLot::with(['material.baseUom', 'material.category', 'product.baseUom', 'warehouse', 'storageLocation'])
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where('stock_lots.warehouse_id', $warehouseId)
            ->where('stock_lots.status', 'Active')
            ->where('stock_lots.available_qty', '>', 0)
            ->where(function ($q) {
                $q->whereNull('stock_lots.qc_status')
                  ->orWhereIn('stock_lots.qc_status', ['QC Approved', 'Released', 'Approved']);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('stock_lots.expiry_date')->orWhereDate('stock_lots.expiry_date', '>=', $today);
            })
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->when($materialId, fn ($q) => $q->where('stock_lots.material_id', $materialId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->whereLike('stock_lots.lot_number', "%{$search}%")
                       ->orWhereLike('materials.name', "%{$search}%")
                       ->orWhereLike('materials.material_code', "%{$search}%")
                       ->orWhereHas('product', fn ($pq) => $pq->whereLike('name', "%{$search}%"))
                       ->orWhereHas('storageLocation', fn ($lq) => $lq->whereLike('location_code', "%{$search}%"));
                });
            })
            ->select('stock_lots.*');

        $allMatching = (clone $baseQuery)
            ->orderByRaw('CASE WHEN stock_lots.expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('stock_lots.expiry_date')
            ->orderBy('stock_lots.id')
            ->limit(250)
            ->get()
            ->filter(fn ($l) => !$l->material || $eligibility->isInventoryItem($l->material))
            ->values();

        $total = $allMatching->count();
        $totalAvailQty = round((float) $allMatching->sum('available_qty'), 4);
        $rows = $allMatching->take(100)->values();

        if ($search === '' && $selectedId && !$rows->contains('id', $selectedId)) {
            $selected = StockLot::with(['material.baseUom', 'material.category', 'product.baseUom', 'warehouse', 'storageLocation'])
                ->where('warehouse_id', $warehouseId)
                ->where('status', 'Active')
                ->where('available_qty', '>', 0)
                ->find($selectedId);
            if ($selected) {
                $rows->prepend($selected);
            }
        }

        return response()->json([
            'total' => $total,
            'has_more' => $total > $rows->count(),
            'total_available_qty' => $totalAvailQty,
            'lots' => $rows->map(fn ($lot) => $this->formatLotPayload($lot))->values(),
        ]);
    }

    protected function formatLotPayload(StockLot $lot): array
    {
        $uom = $lot->material?->baseUom ?? $lot->product?->baseUom;
        $uomCode = $uom?->uom_code ?? $uom?->code ?? '';
        $uomPrecision = $uom?->decimal_precision ?? 2;

        return [
            'id'                  => $lot->id,
            'lot_number'          => $lot->lot_number,
            'warehouse_id'        => $lot->warehouse_id,
            'warehouse_code'      => $lot->warehouse?->code ?? '',
            'warehouse_name'      => $lot->warehouse?->name ?? '',
            'storage_location_id' => $lot->storage_location_id,
            'location_code'       => $lot->storageLocation?->location_code ?? 'Warehouse Level',
            'material_id'         => $lot->material_id,
            'material_code'       => $lot->material?->material_code ?? $lot->product?->product_code ?? '',
            'item_name'           => $lot->material?->name ?? $lot->product?->name ?? '',
            'available_qty'       => (float) $lot->available_qty,
            'uom_code'            => $uomCode,
            'uom_precision'       => (int) $uomPrecision,
            'qc_status'           => $lot->qc_status ?? 'QC Approved',
            'expiry_date'         => $lot->expiry_date ? $lot->expiry_date->format('d-m-Y') : '-',
        ];
    }

    protected function validateTransferRow(
        $validator,
        StockLot $lot,
        mixed $qty,
        ?Warehouse $toWh,
        ?int $toLocId,
        ?int $fromWhId,
        string $lotKey,
        string $qtyKey,
        string $locKey
    ): void {
        $eligibility = app(EligibilityService::class);

        if ($fromWhId && (int) $lot->warehouse_id !== $fromWhId) {
            $validator->errors()->add($lotKey, "Selected lot {$lot->lot_number} does not belong to the selected Source Warehouse.");
        }
        if ($lot->material && !$eligibility->isInventoryItem($lot->material)) {
            $validator->errors()->add($lotKey, "Material '{$lot->material->name}' is not Inventory Applicable.");
        }
        if ($lot->status !== 'Active') {
            $validator->errors()->add($lotKey, "Lot {$lot->lot_number} is not available (status: {$lot->status}).");
        }
        if ($lot->qc_status !== null && !in_array($lot->qc_status, ['QC Approved', 'Released', 'Approved'], true)) {
            $validator->errors()->add($lotKey, "Lot {$lot->lot_number} has QC status '{$lot->qc_status}' and is not eligible for transfer.");
        }
        if ($lot->expiry_date && Carbon::parse($lot->expiry_date)->lt(Carbon::today())) {
            $validator->errors()->add($lotKey, "Expired lot {$lot->lot_number} (expired on {$lot->expiry_date->format('d-m-Y')}) cannot be transferred.");
        }
        if (is_numeric($qty) && (float) $qty > (float) $lot->available_qty) {
            $validator->errors()->add($qtyKey, "Cannot transfer {$qty}. Only {$lot->available_qty} available in lot {$lot->lot_number}.");
        }

        $uomId = $lot->material?->base_uom_id ?? $lot->product?->base_uom_id;
        if ($uomId && $qty !== null) {
            UomDecimalPrecision::check(
                $qty,
                $uomId,
                fn ($msg) => $validator->errors()->add($qtyKey, $msg)
            );
        }

        if ($toWh) {
            if ($toWh->status !== 'Active') {
                $validator->errors()->add('to_warehouse_id', 'Selected Destination Warehouse is Inactive.');
            }
            if ($toWh->supportsDetailedLocationTracking()) {
                if (!$toLocId) {
                    $validator->errors()->add($locKey, "Destination Storage Location is mandatory for Warehouse '{$toWh->name}'.");
                } else {
                    $loc = StorageLocation::find($toLocId);
                    if (!$loc || (int) $loc->warehouse_id !== (int) $toWh->id) {
                        $validator->errors()->add($locKey, 'Selected Destination Storage Location does not belong to the Destination Warehouse.');
                    } elseif ($loc->status !== 'Active') {
                        $validator->errors()->add($locKey, "Storage Location '{$loc->location_code}' is Inactive.");
                    } elseif (!$loc->is_inventory_storage) {
                        $validator->errors()->add($locKey, "Storage Location '{$loc->location_code}' does not allow inventory storage.");
                    }
                }
            }
            $effectiveDestLoc = $toWh->supportsDetailedLocationTracking() ? $toLocId : null;
            if ((int) $lot->warehouse_id === (int) $toWh->id && (int) ($lot->storage_location_id ?? 0) === (int) ($effectiveDestLoc ?? 0)) {
                $validator->errors()->add($locKey, 'Destination Warehouse and Storage Location must differ from the source.');
            }
        }
    }

    public function store(Request $request)
    {
        // Support both flat single-lot transfer and multi-row items[] UI form
        if ($request->has('items') && is_array($request->input('items'))) {
            $validator = Validator::make($request->all(), [
                'transfer_date'            => 'nullable|date',
                'from_warehouse_id'        => 'required|exists:warehouses,id',
                'to_warehouse_id'          => 'required|exists:warehouses,id',
                'remarks'                  => 'nullable|string|max:255',
                'reason'                   => 'nullable|string|max:255',
                'items'                    => 'required|array|min:1',
                'items.*.stock_lot_id'     => 'required|exists:stock_lots,id',
                'items.*.quantity'         => 'required|numeric|min:0.0001',
                'items.*.to_location_id'   => 'nullable|exists:storage_locations,id',
            ]);
            $validator->after(function ($v) use ($request) {
                $fromWhId = (int) $request->input('from_warehouse_id');
                $fromWh = $fromWhId ? Warehouse::find($fromWhId) : null;
                if ($fromWh && $fromWh->status !== 'Active') {
                    $v->errors()->add('from_warehouse_id', 'Selected Source Warehouse is Inactive.');
                }

                $toWhId = (int) $request->input('to_warehouse_id');
                $toWh = $toWhId ? Warehouse::find($toWhId) : null;

                foreach ((array) $request->input('items', []) as $idx => $row) {
                    if (empty($row['stock_lot_id'])) {
                        continue;
                    }
                    $lot = StockLot::with(['material.category', 'material.baseUom', 'product.baseUom'])->find($row['stock_lot_id']);
                    if (!$lot) {
                        continue;
                    }
                    $toLocId = !empty($row['to_location_id']) ? (int) $row['to_location_id'] : null;
                    $this->validateTransferRow(
                        $v,
                        $lot,
                        $row['quantity'] ?? null,
                        $toWh,
                        $toLocId,
                        $fromWhId,
                        "items.{$idx}.stock_lot_id",
                        "items.{$idx}.quantity",
                        "items.{$idx}.to_location_id"
                    );
                }
            });
            $validated = $validator->validate();
            $reason = trim((string) ($validated['reason'] ?? $validated['remarks'] ?? 'Stock Transfer'));
            $transferDate = !empty($validated['transfer_date']) ? Carbon::parse($validated['transfer_date']) : now();
            $items = collect($validated['items'])->map(fn ($r) => [
                'stock_lot_id'           => (int) $r['stock_lot_id'],
                'to_warehouse_id'        => (int) $validated['to_warehouse_id'],
                'to_storage_location_id' => !empty($r['to_location_id']) ? (int) $r['to_location_id'] : null,
                'quantity'               => (float) $r['quantity'],
            ])->all();
        } else {
            $validator = Validator::make($request->all(), [
                'transfer_date'          => 'nullable|date',
                'stock_lot_id'           => 'required|exists:stock_lots,id',
                'to_warehouse_id'        => 'required|exists:warehouses,id',
                'to_storage_location_id' => 'nullable|exists:storage_locations,id',
                'quantity'               => 'required|numeric|min:0.0001',
                'reason'                 => 'nullable|string|max:255',
                'remarks'                => 'nullable|string|max:255',
            ]);
            $validator->after(function ($v) use ($request) {
                if ($request->filled('stock_lot_id')) {
                    $lot = StockLot::with(['material.category', 'material.baseUom', 'product.baseUom'])->find($request->input('stock_lot_id'));
                    $toWh = $request->filled('to_warehouse_id') ? Warehouse::find($request->input('to_warehouse_id')) : null;
                    $toLocId = $request->filled('to_storage_location_id') ? (int) $request->input('to_storage_location_id') : null;
                    if ($lot) {
                        $this->validateTransferRow(
                            $v,
                            $lot,
                            $request->input('quantity'),
                            $toWh,
                            $toLocId,
                            null,
                            'stock_lot_id',
                            'quantity',
                            'to_storage_location_id'
                        );
                    }
                }
            });
            $validated = $validator->validate();
            $reason = trim((string) ($validated['reason'] ?? $validated['remarks'] ?? 'Stock Transfer'));
            $transferDate = !empty($validated['transfer_date']) ? Carbon::parse($validated['transfer_date']) : now();
            $items = [[
                'stock_lot_id'           => (int) $validated['stock_lot_id'],
                'to_warehouse_id'        => (int) $validated['to_warehouse_id'],
                'to_storage_location_id' => !empty($validated['to_storage_location_id']) ? (int) $validated['to_storage_location_id'] : null,
                'quantity'               => (float) $validated['quantity'],
            ]];
        }

        try {
            $lastNo = null;
            DB::transaction(function () use ($items, $reason, $transferDate, &$lastNo) {
                foreach ($items as $item) {
                    $sourceLot = StockLot::with(['material', 'product'])->findOrFail($item['stock_lot_id']);
                    if ((float) $sourceLot->available_qty < $item['quantity']) {
                        throw new \RuntimeException("Cannot transfer {$item['quantity']}. Only {$sourceLot->available_qty} available in lot {$sourceLot->lot_number}.");
                    }

                    $transferNumber = $this->docService->generate('TRANSFER');
                    $lastNo = $transferNumber;

                    $this->stockService->transfer(
                        $sourceLot->id,
                        $item['to_warehouse_id'],
                        $item['to_storage_location_id'],
                        $item['quantity'],
                        $reason,
                        Auth::id() ?? 1,
                        $transferDate,
                        $transferNumber
                    );

                    $uomId = $sourceLot->material?->base_uom_id
                        ?? $sourceLot->product?->base_uom_id
                        ?? Uom::value('id')
                        ?? 1;

                    $destWh = Warehouse::find($item['to_warehouse_id']);
                    $effectiveDestLocId = ($destWh && $destWh->supportsDetailedLocationTracking())
                        ? $item['to_storage_location_id']
                        : null;

                    StockTransfer::create([
                        'transfer_number'          => $transferNumber,
                        'from_warehouse_id'        => $sourceLot->warehouse_id,
                        'from_storage_location_id' => $sourceLot->storage_location_id,
                        'to_warehouse_id'          => $item['to_warehouse_id'],
                        'to_storage_location_id'   => $effectiveDestLocId,
                        'material_id'              => $sourceLot->material_id,
                        'product_id'               => $sourceLot->product_id,
                        'stock_lot_id'             => $sourceLot->id,
                        'quantity'                 => $item['quantity'],
                        'uom_id'                   => $uomId,
                        'transfer_date'            => $transferDate,
                        'status'                   => 'Posted',
                        'reason'                   => $reason,
                        'transferred_by'           => Auth::id() ?? 1,
                    ]);
                }
            });

            return redirect()->route('inventory.transfers.index')->with('success', "Stock transfer {$lastNo} posted successfully.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Transfer failed: ' . $e->getMessage());
        }
    }

    public function show(StockTransfer $transfer)
    {
        $transfer->load(['fromWarehouse', 'toWarehouse', 'fromLocation', 'toLocation', 'material', 'product', 'stockLot', 'uom', 'transferredByUser']);
        return view('inventory.transfers.show', compact('transfer'));
    }

    public function edit($id = null)
    {
        return redirect()->back();
    }
}
