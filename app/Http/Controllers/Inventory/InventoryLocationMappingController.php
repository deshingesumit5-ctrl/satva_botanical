<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use App\Services\EligibilityService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InventoryLocationMappingController extends Controller
{
    public function __construct(protected StockService $stockService)
    {
    }

    public function index(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $categories = MaterialCategory::orderBy('name')->get();
        $eligibility = app(EligibilityService::class);
        $materials = Material::with(['category', 'baseUom'])
            ->finalized()
            ->orderBy('name')
            ->get(['id', 'material_code', 'name', 'category_id', 'base_uom_id', 'inventory_applicable', 'lot_tracking', 'material_status'])
            ->filter(fn ($m) => $eligibility->isInventoryItem($m))
            ->values();

        $selectedWarehouseIds = Warehouse::resolveSelectedFilterIds($request);
        $locId = $request->input('storage_location_id');
        $matId = $request->input('material_id');
        $catId = $request->input('category_id');
        $qc = $request->input('qc_status');
        $lotNo = trim((string) $request->input('lot_number'));
        $avail = $request->input('availability');
        $lotStatus = $request->input('status');
        $txSource = $request->input('transaction_source') ?: $request->input('transaction_source_type');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');

        $query = InventoryLocationBalance::with([
            'material.baseUom',
            'material.category',
            'product.baseUom',
            'stockLot',
            'warehouse',
            'storageLocation',
            'lastTransaction',
        ])->leftJoin('materials', 'materials.id', '=', 'inventory_location_balances.material_id')
          ->where(function ($q) {
              $q->whereNull('inventory_location_balances.material_id')
                ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
          })
          ->select('inventory_location_balances.*');

        if (!empty($selectedWarehouseIds)) {
            $query->whereIn('inventory_location_balances.warehouse_id', $selectedWarehouseIds);
        }
        if ($locId) {
            $query->where('inventory_location_balances.storage_location_id', $locId);
        }
        if ($matId) {
            $query->where('inventory_location_balances.material_id', $matId);
        }
        if ($catId) {
            $query->where('materials.category_id', $catId);
        }
        if ($qc) {
            $query->where('inventory_location_balances.qc_status', $qc);
        }
        if ($lotNo !== '') {
            $query->whereHas('stockLot', fn ($lq) => $lq->whereLike('lot_number', "%{$lotNo}%"));
        }
        if ($lotStatus) {
            if ($lotStatus === 'Expired') {
                $query->whereHas('stockLot', function ($lq) {
                    $lq->where('status', 'Expired')
                       ->orWhereDate('expiry_date', '<', Carbon::today()->toDateString());
                });
            } else {
                $query->whereHas('stockLot', fn ($lq) => $lq->where('status', $lotStatus));
            }
        }
        if ($avail) {
            if ($avail === 'available') {
                $query->where('inventory_location_balances.available_quantity', '>', 0);
            } elseif ($avail === 'reserved') {
                $query->where('inventory_location_balances.reserved_quantity', '>', 0);
            } elseif ($avail === 'empty') {
                $query->where('inventory_location_balances.physical_quantity', '<=', 0);
            }
        }

        $balances = $query->orderByDesc('inventory_location_balances.updated_at')
            ->paginate(20)
            ->withQueryString();

        $summaryTotals = [
            'physical'  => (float) InventoryLocationBalance::leftJoin('materials', 'materials.id', '=', 'inventory_location_balances.material_id')
                ->where(fn ($q) => $q->whereNull('inventory_location_balances.material_id')->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'"))
                ->sum('physical_quantity'),
            'reserved'  => (float) InventoryLocationBalance::sum('reserved_quantity'),
            'available' => (float) InventoryLocationBalance::leftJoin('materials', 'materials.id', '=', 'inventory_location_balances.material_id')
                ->where(fn ($q) => $q->whereNull('inventory_location_balances.material_id')->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'"))
                ->sum('available_quantity'),
        ];

        $locations = StorageLocation::when(!empty($selectedWarehouseIds), fn ($q) => $q->whereIn('warehouse_id', $selectedWarehouseIds))
            ->where('status', 'Active')
            ->orderBy('location_code')
            ->limit(200)
            ->get(['id', 'location_code', 'name', 'warehouse_id']);

        $resQuery = InventoryReservation::with(['material.baseUom', 'product.baseUom', 'stockLot', 'warehouse', 'storageLocation'])
            ->whereIn('status', ['Active', 'Partially Consumed']);

        if (!empty($selectedWarehouseIds)) {
            $resQuery->whereIn('warehouse_id', $selectedWarehouseIds);
        }
        if ($locId) {
            $resQuery->where('storage_location_id', $locId);
        }
        if ($matId) {
            $resQuery->where('material_id', $matId);
        }
        if ($catId) {
            $resQuery->whereHas('material', fn ($mq) => $mq->where('category_id', $catId));
        }
        if ($lotNo !== '') {
            $resQuery->whereHas('stockLot', fn ($lq) => $lq->whereLike('lot_number', "%{$lotNo}%"));
        }

        $reservations = $resQuery->latest('id')->limit(50)->get();

        $txQuery = InventoryTransaction::with(['warehouse', 'createdByUser', 'postedByUser', 'details.material', 'details.stockLot', 'details.storageLocation']);

        if (!empty($selectedWarehouseIds)) {
            $txQuery->where(function ($q) use ($selectedWarehouseIds) {
                $q->whereIn('warehouse_id', $selectedWarehouseIds)
                  ->orWhereHas('details', fn ($dq) => $dq->whereIn('warehouse_id', $selectedWarehouseIds));
            });
        }
        if ($locId) {
            $txQuery->whereHas('details', fn ($dq) => $dq->where('storage_location_id', $locId));
        }
        if ($matId) {
            $txQuery->whereHas('details', fn ($dq) => $dq->where('material_id', $matId));
        }
        if ($catId) {
            $txQuery->whereHas('details.material', fn ($mq) => $mq->where('category_id', $catId));
        }
        if ($lotNo !== '') {
            $txQuery->whereHas('details.stockLot', fn ($lq) => $lq->whereLike('lot_number', "%{$lotNo}%"));
        }
        if ($txSource) {
            $txQuery->where('transaction_source_type', $txSource);
        }
        if ($dateFrom) {
            $txQuery->whereDate('transaction_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $txQuery->whereDate('transaction_date', '<=', $dateTo);
        }

        $transactions = $txQuery->latest('id')->limit(50)->get();

        $transactionSources = collect([
            'OPENING_STOCK',
            'PURCHASE_GRN',
            'PURCHASE_GRN_EDIT',
            'PRODUCTION_OUTPUT',
            'PRODUCTION_ISSUE',
            'PRODUCTION_CONSUMPTION',
            'SALES_DISPATCH',
            'STOCK_TRANSFER',
            'STOCK_ADJUSTMENT',
            'STOCK_REVERSAL',
            'STOCK_RETURN',
            'RESERVATION',
            'RESERVATION_RELEASE',
        ])->merge(
            InventoryTransaction::distinct()->pluck('transaction_source_type')
        )->filter()->unique()->values();

        return view('inventory.location-mapping.index', compact(
            'balances',
            'warehouses',
            'categories',
            'materials',
            'locations',
            'summaryTotals',
            'reservations',
            'transactions',
            'transactionSources',
            'selectedWarehouseIds'
        ));
    }

    /**
     * AJAX endpoint to dynamically reload Storage Location filter options when Warehouse changes.
     */
    public function locations(Request $request)
    {
        $warehouseIds = Warehouse::resolveSelectedFilterIds($request);
        $search = trim((string) $request->input('q'));
        $selectedId = $request->filled('selected_id') ? (int) $request->input('selected_id') : null;

        $baseQuery = StorageLocation::where('status', 'Active')
            ->when(!empty($warehouseIds), fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->whereLike('location_code', "%{$search}%")
                       ->orWhereLike('name', "%{$search}%");
                });
            });

        $total = (clone $baseQuery)->count();
        $rows = (clone $baseQuery)
            ->orderBy('location_code')
            ->limit(200)
            ->get(['id', 'location_code', 'name', 'warehouse_id']);

        if ($search === '' && $selectedId && !$rows->contains('id', $selectedId)) {
            $extra = StorageLocation::where('status', 'Active')
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->find($selectedId, ['id', 'location_code', 'name', 'warehouse_id']);
            if ($extra) {
                $rows->prepend($extra);
            }
        }

        return response()->json([
            'total'     => $total,
            'has_more'  => $total > $rows->count(),
            'locations' => $rows,
        ]);
    }

    /**
     * AJAX lookup for eligible available stock lots in Reserve Stock modal.
     */
    public function eligibleLots(Request $request)
    {
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        $materialId = $request->filled('material_id') ? (int) $request->input('material_id') : null;
        $search = trim((string) $request->input('q'));
        $selectedId = $request->filled('selected_id') ? (int) $request->input('selected_id') : null;
        $today = Carbon::today()->toDateString();
        $eligibility = app(EligibilityService::class);

        $baseQuery = StockLot::with(['material.baseUom', 'material.category', 'product.baseUom', 'warehouse', 'storageLocation'])
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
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
            ->when($warehouseId, fn ($q) => $q->where('stock_lots.warehouse_id', $warehouseId))
            ->when($materialId, fn ($q) => $q->where('stock_lots.material_id', $materialId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sq) use ($search) {
                    $sq->whereLike('stock_lots.lot_number', "%{$search}%")
                       ->orWhereLike('materials.name', "%{$search}%")
                       ->orWhereLike('materials.material_code', "%{$search}%")
                       ->orWhereHas('warehouse', fn ($wq) => $wq->whereLike('name', "%{$search}%")->orWhereLike('code', "%{$search}%"))
                       ->orWhereHas('storageLocation', fn ($lq) => $lq->whereLike('location_code', "%{$search}%"));
                });
            })
            ->select('stock_lots.*');

        $rows = $baseQuery
            ->orderByRaw('CASE WHEN stock_lots.expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('stock_lots.expiry_date')
            ->orderBy('stock_lots.id')
            ->limit(150)
            ->get()
            ->filter(fn ($l) => !$l->material || $eligibility->isInventoryItem($l->material))
            ->take(100)
            ->values();

        if ($search === '' && $selectedId && !$rows->contains('id', $selectedId)) {
            $selected = StockLot::with(['material.baseUom', 'product.baseUom', 'warehouse', 'storageLocation'])->find($selectedId);
            if ($selected) {
                $rows->prepend($selected);
            }
        }

        return response()->json([
            'lots' => $rows->map(function ($l) {
                $uom = $l->material?->baseUom ?? $l->product?->baseUom;
                return [
                    'id'            => $l->id,
                    'lot_number'    => $l->lot_number,
                    'material_id'   => $l->material_id,
                    'item_name'     => $l->material?->name ?? $l->product?->name ?? '-',
                    'warehouse_id'  => $l->warehouse_id,
                    'warehouse'     => $l->warehouse?->name ?? '-',
                    'warehouse_code'=> $l->warehouse?->code ?? '-',
                    'location'      => $l->storageLocation?->location_code ?? 'Warehouse Level',
                    'available_qty' => (float) $l->available_qty,
                    'uom_code'      => $uom?->uom_code ?? $uom?->code ?? '',
                    'uom_precision' => (int) ($uom?->decimal_precision ?? 2),
                    'qc_status'     => $l->qc_status ?? 'QC Approved',
                    'expiry_date'   => $l->expiry_date ? $l->expiry_date->format('d-m-Y') : '-',
                ];
            })->values(),
        ]);
    }

    public function fifoSuggestions(Request $request)
    {
        $materialId = (int) $request->input('material_id');
        if (!$materialId) {
            return response()->json(['mode' => strtoupper($request->input('mode', 'FEFO')), 'lots' => []]);
        }
        $mode = $request->input('mode', 'FEFO');
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;

        $lots = $this->stockService->suggestLotsFifoFefo($materialId, $mode, $warehouseId)
            ->map(function ($l) {
                $uom = $l->material?->baseUom ?? $l->product?->baseUom;
                return [
                    'id'                  => $l->id,
                    'lot_number'          => $l->lot_number,
                    'material_id'         => $l->material_id,
                    'warehouse_id'        => $l->warehouse_id,
                    'warehouse'           => $l->warehouse?->name,
                    'storage_location_id' => $l->storage_location_id,
                    'location'            => $l->storageLocation?->location_code ?? 'Warehouse Level',
                    'available_qty'       => (float) $l->available_qty,
                    'uom_code'            => $uom?->uom_code ?? $uom?->code ?? '',
                    'uom_precision'       => (int) ($uom?->decimal_precision ?? 2),
                    'expiry_date'         => $l->expiry_date ? Carbon::parse($l->expiry_date)->format('d-m-Y') : '-',
                    'received_date'       => $l->created_at ? $l->created_at->format('d-m-Y') : '-',
                    'qc_status'           => $l->qc_status,
                ];
            });

        return response()->json(['mode' => strtoupper($mode), 'lots' => $lots]);
    }

    public function reserve(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'stock_lot_id'       => 'required|exists:stock_lots,id',
            'quantity'           => 'required|numeric|min:0.0001',
            'source_type'        => 'required|in:Production,Sales',
            'source_document_no' => 'nullable|string|max:80',
        ]);

        $validator->after(function ($v) use ($request) {
            if (!$request->filled('stock_lot_id')) {
                return;
            }
            $lot = StockLot::with(['material.category', 'material.baseUom', 'product.baseUom'])->find($request->input('stock_lot_id'));
            if (!$lot) {
                return;
            }
            if ($lot->material && !app(EligibilityService::class)->isInventoryItem($lot->material)) {
                $v->errors()->add('stock_lot_id', "Material '{$lot->material->name}' is not Inventory Applicable.");
            }
            $qty = $request->input('quantity');
            if (is_numeric($qty) && (float) $qty > (float) $lot->available_qty) {
                $v->errors()->add('quantity', "Reserved quantity ({$qty}) cannot exceed available quantity ({$lot->available_qty}).");
            }
            $uomId = $lot->material?->base_uom_id ?? $lot->product?->base_uom_id;
            if ($uomId && $qty !== null) {
                UomDecimalPrecision::check(
                    $qty,
                    $uomId,
                    fn ($msg) => $v->errors()->add('quantity', $msg)
                );
            }
        });

        $validated = $validator->validate();

        try {
            $res = $this->stockService->createReservation($validated);
            return redirect()->route('inventory.location-mapping.index')
                ->with('success', "Reservation {$res->reservation_code} created for {$res->reserved_quantity}.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function releaseReservation(Request $request, InventoryReservation $reservation)
    {
        $validator = Validator::make($request->all(), [
            'quantity' => 'required|numeric|min:0.0001',
            'reason'   => 'required|string|max:255',
        ]);

        $validator->after(function ($v) use ($request, $reservation) {
            $qty = $request->input('quantity');
            if (is_numeric($qty) && (float) $qty > $reservation->remaining_reserved) {
                $v->errors()->add('quantity', "Release quantity ({$qty}) exceeds remaining reserved quantity ({$reservation->remaining_reserved}).");
            }
            $uomId = $reservation->material?->base_uom_id ?? $reservation->product?->base_uom_id;
            if ($uomId && $qty !== null) {
                UomDecimalPrecision::check(
                    $qty,
                    $uomId,
                    fn ($msg) => $v->errors()->add('quantity', $msg)
                );
            }
        });

        $validated = $validator->validate();

        try {
            $this->stockService->releaseReservation(
                $reservation->id,
                (float) $validated['quantity'],
                $validated['reason']
            );
            return redirect()->route('inventory.location-mapping.index')
                ->with('success', "Reservation {$reservation->reservation_code} released ({$validated['quantity']}).");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reverseTransaction(Request $request, InventoryTransaction $transaction)
    {
        $request->validate(['reason' => 'required|string|max:255']);
        try {
            $rev = $this->stockService->reverseTransaction($transaction->id, $request->input('reason'));
            return redirect()->route('inventory.location-mapping.index')
                ->with('success', "Transaction {$transaction->transaction_number} reversed via {$rev->transaction_number}.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
