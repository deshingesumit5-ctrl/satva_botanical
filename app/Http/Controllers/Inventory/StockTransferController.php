<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockLot;
use App\Models\StockTransfer;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Rules\UomDecimalPrecision;
use App\Services\DocumentNumberService;
use App\Services\StockService;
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

        $transfers = $query->latest()->paginate(10)->withQueryString();

        return view('inventory.transfers.index', compact('transfers'));
    }

    public function create()
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $locations = StorageLocation::where('status', 'Active')
            ->where('is_inventory_storage', true)
            ->orderBy('location_code')
            ->get(['id', 'warehouse_id', 'location_code', 'name']);

        $eligibility = app(\App\Services\EligibilityService::class);
        $lots = StockLot::with(['material.baseUom', 'material.category', 'product.baseUom', 'warehouse', 'storageLocation'])
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where('stock_lots.status', 'Active')
            ->where('stock_lots.available_qty', '>', 0)
            ->select('stock_lots.*')
            ->get()
            ->filter(fn($l) => !$l->material || $eligibility->isInventoryItem($l->material))
            ->values();

        return view('inventory.transfers.create', compact('warehouses', 'locations', 'lots'));
    }

    public function store(Request $request)
    {
        // Support both flat single-lot transfer and multi-row items[] UI form
        if ($request->has('items') && is_array($request->input('items'))) {
            $validator = Validator::make($request->all(), [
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
                $eligibility = app(\App\Services\EligibilityService::class);
                $fromWhId = (int) $request->input('from_warehouse_id');
                $toWhId = (int) $request->input('to_warehouse_id');
                $toWh = $toWhId ? Warehouse::find($toWhId) : null;

                foreach ((array) $request->input('items', []) as $idx => $row) {
                    if (empty($row['stock_lot_id'])) continue;
                    $lot = StockLot::with(['material.category', 'material.baseUom', 'product.baseUom'])->find($row['stock_lot_id']);
                    if (!$lot) continue;

                    if ($fromWhId && (int) $lot->warehouse_id !== $fromWhId) {
                        $v->errors()->add("items.{$idx}.stock_lot_id", "Selected lot {$lot->lot_number} does not belong to the selected Source Warehouse.");
                    }
                    if ($lot->material && !$eligibility->isInventoryItem($lot->material)) {
                        $v->errors()->add("items.{$idx}.stock_lot_id", "Material '{$lot->material->name}' is not Inventory Applicable.");
                    }
                    if (isset($row['quantity']) && is_numeric($row['quantity']) && (float) $row['quantity'] > (float) $lot->available_qty) {
                        $v->errors()->add("items.{$idx}.quantity", "Cannot transfer {$row['quantity']}. Only {$lot->available_qty} available in lot {$lot->lot_number}.");
                    }
                    $uomId = $lot->material?->base_uom_id ?? $lot->product?->base_uom_id;
                    if ($uomId && isset($row['quantity'])) {
                        UomDecimalPrecision::check(
                            $row['quantity'],
                            $uomId,
                            fn ($msg) => $v->errors()->add("items.{$idx}.quantity", $msg)
                        );
                    }
                    if ($toWh && $toWh->supportsDetailedLocationTracking() && empty($row['to_location_id'])) {
                        $v->errors()->add("items.{$idx}.to_location_id", "Destination Storage Location is mandatory for Warehouse '{$toWh->name}'.");
                    }
                }
            });
            $validated = $validator->validate();
            $reason = trim((string) ($validated['reason'] ?? $validated['remarks'] ?? 'Stock Transfer'));
            $items = collect($validated['items'])->map(fn ($r) => [
                'stock_lot_id'           => (int) $r['stock_lot_id'],
                'to_warehouse_id'        => (int) $validated['to_warehouse_id'],
                'to_storage_location_id' => !empty($r['to_location_id']) ? (int) $r['to_location_id'] : null,
                'quantity'               => (float) $r['quantity'],
            ])->all();
        } else {
            $validator = Validator::make($request->all(), [
                'stock_lot_id'           => 'required|exists:stock_lots,id',
                'to_warehouse_id'        => 'required|exists:warehouses,id',
                'to_storage_location_id' => 'nullable|exists:storage_locations,id',
                'quantity'               => 'required|numeric|min:0.0001',
                'reason'                 => 'nullable|string|max:255',
                'remarks'                => 'nullable|string|max:255',
            ]);
            $validator->after(function ($v) use ($request) {
                if ($request->filled('stock_lot_id')) {
                    $lot = StockLot::with(['material.category', 'product'])->find($request->input('stock_lot_id'));
                    if ($lot?->material && !app(\App\Services\EligibilityService::class)->isInventoryItem($lot->material)) {
                        $v->errors()->add('stock_lot_id', "Material '{$lot->material->name}' is not Inventory Applicable.");
                    }
                    $uomId = $lot?->uom_id ?? $lot?->material?->base_uom_id ?? $lot?->product?->base_uom_id;
                    UomDecimalPrecision::check(
                        $request->input('quantity'),
                        $uomId,
                        fn ($msg) => $v->errors()->add('quantity', $msg)
                    );
                }
            });
            $validated = $validator->validate();
            $reason = trim((string) ($validated['reason'] ?? $validated['remarks'] ?? 'Stock Transfer'));
            $items = [[
                'stock_lot_id'           => (int) $validated['stock_lot_id'],
                'to_warehouse_id'        => (int) $validated['to_warehouse_id'],
                'to_storage_location_id' => !empty($validated['to_storage_location_id']) ? (int) $validated['to_storage_location_id'] : null,
                'quantity'               => (float) $validated['quantity'],
            ]];
        }

        try {
            $lastNo = null;
            DB::transaction(function () use ($items, $reason, &$lastNo) {
                foreach ($items as $item) {
                    $sourceLot = StockLot::findOrFail($item['stock_lot_id']);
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
                        Auth::id() ?? 1
                    );

                    $uomId = $sourceLot->material?->base_uom_id
                        ?? $sourceLot->product?->base_uom_id
                        ?? \App\Models\Uom::value('id')
                        ?? 1;

                    StockTransfer::create([
                        'transfer_number'          => $transferNumber,
                        'from_warehouse_id'        => $sourceLot->warehouse_id,
                        'from_storage_location_id' => $sourceLot->storage_location_id,
                        'to_warehouse_id'          => $item['to_warehouse_id'],
                        'to_storage_location_id'   => $item['to_storage_location_id'],
                        'material_id'              => $sourceLot->material_id,
                        'product_id'               => $sourceLot->product_id,
                        'stock_lot_id'             => $sourceLot->id,
                        'quantity'                 => $item['quantity'],
                        'uom_id'                   => $uomId,
                        'transfer_date'            => now(),
                        'status'                   => 'Completed',
                        'reason'                   => $reason,
                        'transferred_by'           => Auth::id() ?? 1,
                    ]);
                }
            });

            return redirect()->route('inventory.transfers.index')->with('success', "Stock transfer {$lastNo} completed successfully.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Transfer failed: ' . $e->getMessage());
        }
    }

    public function show(StockTransfer $transfer)
    {
        $transfer->load(['fromWarehouse', 'toWarehouse', 'fromLocation', 'toLocation', 'material', 'product', 'stockLot', 'transferredByUser']);
        return view('inventory.transfers.show', compact('transfer'));
    }

    public function edit($id = null)
    {
        return redirect()->back();
    }
}
