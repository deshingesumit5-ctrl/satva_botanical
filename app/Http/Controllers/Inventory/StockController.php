<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\Product;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StockController extends Controller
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
        $query = StockLot::with(['material.baseUom', 'product.baseUom', 'warehouse', 'storageLocation'])
            ->where('status', 'Active')
            ->where('available_qty', '>', 0);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('lot_number', "%{$search}%")
                  ->orWhereHas('material', function ($mq) use ($search) {
                      $mq->whereLike('name', "%{$search}%")
                         ->orWhereLike('material_code', "%{$search}%");
                  })
                  ->orWhereHas('product', function ($pq) use ($search) {
                      $pq->whereLike('name', "%{$search}%")
                         ->orWhereLike('product_code', "%{$search}%");
                  });
            });
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        $lots = $query->latest()->paginate(15)->withQueryString();
        $warehouses = Warehouse::where('status', 'Active')->get();

        return view('inventory.stock.index', compact('lots', 'warehouses'));
    }

    public function ledger(Request $request)
    {
        $query = StockLedger::with(['material', 'product', 'warehouse', 'stockLot', 'creator']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('transaction_number', "%{$search}%")
                  ->orWhereLike('reference_no', "%{$search}%")
                  ->orWhereLike('transaction_type', "%{$search}%")
                  ->orWhereHas('stockLot', function ($lq) use ($search) {
                      $lq->whereLike('lot_number', "%{$search}%");
                  })
                  ->orWhereHas('material', function ($mq) use ($search) {
                      $mq->whereLike('name', "%{$search}%")
                         ->orWhereLike('material_code', "%{$search}%");
                  })
                  ->orWhereHas('product', function ($pq) use ($search) {
                      $pq->whereLike('name', "%{$search}%")
                         ->orWhereLike('product_code', "%{$search}%");
                  });
            });
        }

        if ($materialId = $request->input('material_id')) {
            $query->where('material_id', $materialId);
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($fromDate = $request->input('from_date')) {
            $query->whereDate('transaction_date', '>=', $fromDate);
        }

        if ($toDate = $request->input('to_date')) {
            $query->whereDate('transaction_date', '<=', $toDate);
        }

        $ledgerEntries = $query->latest('id')->paginate(25)->withQueryString();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with('category')->where('status', 'Active')->orderBy('name')->get()
            ->filter(fn($m) => $eligibility->isInventoryItem($m))
            ->values();
        $warehouses = Warehouse::where('status', 'Active')->get();

        return view('inventory.stock.ledger', compact('ledgerEntries', 'materials', 'warehouses'));
    }

    public function lots(Request $request)
    {
        $query = StockLot::with(['material.baseUom', 'product.baseUom', 'warehouse', 'storageLocation', 'supplier']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('lot_number', "%{$search}%")
                  ->orWhereLike('qc_status', "%{$search}%")
                  ->orWhereLike('status', "%{$search}%")
                  ->orWhereHas('material', function ($mq) use ($search) {
                      $mq->whereLike('name', "%{$search}%")
                         ->orWhereLike('material_code', "%{$search}%");
                  })
                  ->orWhereHas('product', function ($pq) use ($search) {
                      $pq->whereLike('name', "%{$search}%")
                         ->orWhereLike('product_code', "%{$search}%");
                  });
            });
        }

        if ($status = $request->input('status')) {
            if ($status === 'Available') {
                $query->where('status', 'Active')
                    ->where('available_qty', '>', 0)
                    ->whereIn('qc_status', ['QC Approved', 'Released']);
            } elseif ($status === 'Quarantine') {
                $query->where('qc_status', 'QC Hold');
            } elseif ($status === 'Reserved') {
                $query->where('reserved_qty', '>', 0);
            } else {
                $query->where('status', $status);
            }
        }

        if ($qcStatus = $request->input('qc_status')) {
            $query->where('qc_status', $qcStatus);
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        $lots = $query->latest()->paginate(20)->withQueryString();
        $warehouses = Warehouse::where('status', 'Active')->get();

        return view('inventory.stock.lots', compact('lots', 'warehouses'));
    }

    public function openingEntryForm()
    {
        return redirect()->route('masters.materials.index')
            ->with('info', 'Opening / Initial Stock is configured and posted exclusively through the Material Master Draft-to-Finalization workflow.');
    }

    public function openingEntry(Request $request)
    {
        return redirect()->route('masters.materials.index')
            ->with('error', 'Separate Opening Stock entry is disabled. Please enter Initial Stock inside Material Master before Finalization.');
    }
}
