<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Models\InventoryTransaction;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Http\Request;

class InventoryLocationMappingController extends Controller
{
    public function __construct(protected StockService $stockService)
    {
    }

    public function index(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $categories = MaterialCategory::orderBy('name')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with('category')->finalized()->orderBy('name')->get(['id', 'material_code', 'name', 'category_id', 'inventory_applicable', 'lot_tracking', 'material_status'])
            ->filter(fn($m) => $eligibility->isInventoryItem($m))
            ->values();

        $query = InventoryLocationBalance::with([
            'material.baseUom',
            'material.category',
            'product.baseUom',
            'stockLot',
            'warehouse',
            'storageLocation',
        ])->leftJoin('materials', 'materials.id', '=', 'inventory_location_balances.material_id')
          ->where(function ($q) {
              $q->whereNull('inventory_location_balances.material_id')
                ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
          })
          ->select('inventory_location_balances.*');

        if ($whId = $request->input('warehouse_id')) {
            $query->where('inventory_location_balances.warehouse_id', $whId);
        }
        if ($locId = $request->input('storage_location_id')) {
            $query->where('inventory_location_balances.storage_location_id', $locId);
        }
        if ($matId = $request->input('material_id')) {
            $query->where('inventory_location_balances.material_id', $matId);
        }
        if ($catId = $request->input('category_id')) {
            $query->where('materials.category_id', $catId);
        }
        if ($qc = $request->input('qc_status')) {
            $query->where('inventory_location_balances.qc_status', $qc);
        }
        if ($lotNo = trim((string) $request->input('lot_number'))) {
            $query->whereHas('stockLot', fn ($lq) => $lq->whereLike('lot_number', "%{$lotNo}%"));
        }
        if ($avail = $request->input('availability')) {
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

        $locations = StorageLocation::when($request->input('warehouse_id'), fn ($q, $id) => $q->where('warehouse_id', $id))
            ->where('status', 'Active')
            ->orderBy('location_code')
            ->limit(200)
            ->get(['id', 'location_code', 'name', 'warehouse_id']);

        $reservations = InventoryReservation::with(['material', 'stockLot', 'warehouse', 'storageLocation'])
            ->whereIn('status', ['Active', 'Partially Consumed'])
            ->latest('id')
            ->limit(50)
            ->get();

        $transactions = InventoryTransaction::with(['warehouse', 'createdByUser', 'details.material', 'details.stockLot', 'details.storageLocation'])
            ->latest('id')
            ->limit(50)
            ->get();

        return view('inventory.location-mapping.index', compact(
            'balances',
            'warehouses',
            'categories',
            'materials',
            'locations',
            'summaryTotals',
            'reservations',
            'transactions'
        ));
    }

    public function fifoSuggestions(Request $request)
    {
        $materialId = (int) $request->input('material_id');
        if (!$materialId) {
            return response()->json(['lots' => []]);
        }
        $mode = $request->input('mode', 'FEFO');
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;

        $lots = $this->stockService->suggestLotsFifoFefo($materialId, $mode, $warehouseId)
            ->map(fn ($l) => [
                'id'            => $l->id,
                'lot_number'    => $l->lot_number,
                'warehouse'     => $l->warehouse?->name,
                'location'      => $l->storageLocation?->location_code ?? 'Warehouse Level',
                'available_qty' => (float) $l->available_qty,
                'expiry_date'   => $l->expiry_date ? \Carbon\Carbon::parse($l->expiry_date)->format('d-m-Y') : '-',
                'qc_status'     => $l->qc_status,
            ]);

        return response()->json(['mode' => strtoupper($mode), 'lots' => $lots]);
    }

    public function reserve(Request $request)
    {
        $validated = $request->validate([
            'stock_lot_id'       => 'required|exists:stock_lots,id',
            'quantity'           => 'required|numeric|min:0.0001',
            'source_type'        => 'required|in:Production,Sales',
            'source_document_no' => 'nullable|string|max:80',
        ]);

        try {
            $res = $this->stockService->createReservation($validated);
            return redirect()->route('inventory.location-mapping.index')
                ->with('success', "Reservation {$res->reservation_code} created for {$res->reserved_quantity}.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function releaseReservation(Request $request, InventoryReservation $reservation)
    {
        try {
            $this->stockService->releaseReservation(
                $reservation->id,
                $request->filled('quantity') ? (float) $request->input('quantity') : null,
                $request->input('reason', 'Released manually')
            );
            return redirect()->route('inventory.location-mapping.index')
                ->with('success', "Reservation {$reservation->reservation_code} released.");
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
