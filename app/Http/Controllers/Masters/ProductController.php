<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreProductRequest;
use App\Http\Requests\Masters\UpdateProductRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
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
        $query = Product::with(['category', 'baseUom']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('product_code', "%{$search}%")
                    ->orWhereLike('hsn_code', "%{$search}%")
                    ->orWhereLike('part_number', "%{$search}%")
                    ->orWhereLike('product_type', "%{$search}%")
                    ->orWhereHas('category', fn ($cq) => $cq->whereLike('name', "%{$search}%"));
            });
        }

        if ($categoryId = $request->input('category_id')) {
            $query->where('product_category_id', $categoryId);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $products = $query->latest()->paginate($perPage)->withQueryString();
        $categories = $request->header('X-Sattva-Master-Fragment') === '1'
            ? collect()
            : ProductCategory::where('status', 'Active')->get();

        return view('masters.products.index', compact('products', 'categories'));
    }

    public function create()
    {
        $categories = ProductCategory::where('status', 'Active')->get();
        $uoms = Uom::dropdownOptions(true);
        $allUoms = Uom::dropdownOptions(false);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $materialTypeWarehouseMap = $this->buildMaterialTypeWarehouseMap($warehouses);
        $warehouseLocationsMap = $this->buildWarehouseLocationsMap($warehouses);
        $rackOptions = $this->getRackOptions();

        return view('masters.products.create', compact(
            'categories',
            'uoms',
            'allUoms',
            'warehouses',
            'materialTypeWarehouseMap',
            'warehouseLocationsMap',
            'rackOptions'
        ));
    }

    public function store(StoreProductRequest $request)
    {
        $validated = $request->validated();

        $openingStockAvailable = $request->boolean('opening_stock_available');
        $openingRows = $validated['opening_stock_rows'] ?? [];
        $openingQty = (float) ($validated['opening_quantity'] ?? 0);
        $openingLotNo = $validated['opening_lot_no'] ?? null;
        $openingWarehouseId = $validated['opening_warehouse_id'] ?? null;
        unset(
            $validated['opening_stock_available'],
            $validated['opening_stock_rows'],
            $validated['opening_quantity'],
            $validated['opening_lot_no'],
            $validated['opening_warehouse_id']
        );

        $validated['batch_tracking'] = $request->boolean('batch_tracking', true);
        $validated['manufacturing_date_required'] = $request->boolean('manufacturing_date_required', true);
        $validated['expiry_date_required'] = $request->boolean('expiry_date_required', true);
        $validated['qc_required'] = $request->boolean('qc_required', true);
        $validated['is_saleable'] = $request->boolean('is_saleable', true);
        $validated['gst_applicable'] = (bool) ($validated['gst_applicable'] ?? $request->boolean('gst_applicable', true));
        $validated['cess_applicable'] = $validated['gst_applicable']
            ? (bool) ($validated['cess_applicable'] ?? $request->boolean('cess_applicable', false))
            : false;
        if (!$validated['gst_applicable']) {
            $validated['gst_rate'] = 0;
            $validated['cess_rate'] = null;
        } elseif (!$validated['cess_applicable']) {
            $validated['cess_rate'] = null;
        }

        $validated['shelf_life_applicable'] = (bool) ($validated['shelf_life_applicable'] ?? $request->boolean('shelf_life_applicable', false));
        if (!$validated['shelf_life_applicable']) {
            $validated['shelf_life'] = null;
        }
        $validated['shelf_life_unit'] = $validated['shelf_life_unit'] ?? 'Months';

        $validated['part_number'] = isset($validated['part_number']) && trim((string) $validated['part_number']) !== ''
            ? trim((string) $validated['part_number'])
            : '0';
        $validated['rack_number'] = isset($validated['rack_number']) && trim((string) $validated['rack_number']) !== ''
            ? trim((string) $validated['rack_number'])
            : '0';
        $validated['min_stock'] = $validated['min_stock'] ?? 0;
        $validated['moq'] = $validated['moq'] ?? 0;

        $product = DB::transaction(function () use (
            $validated,
            $openingStockAvailable,
            $openingRows,
            $openingQty,
            $openingLotNo,
            $openingWarehouseId
        ) {
            if (empty($validated['product_code'])) {
                $validated['product_code'] = $this->generateUniqueSku();
            }

            $product = Product::create($validated);
            $product->load('baseUom');
            AuditService::log('masters', $product->product_code, 'create', null, $product->toArray(), 'Created product');

            $uomCode = $product->baseUom?->uom_code ?? '';

            if ($openingStockAvailable && !empty($openingRows)) {
                try {
                    foreach ($openingRows as $row) {
                        $rowQty = (float) ($row['quantity'] ?? 0);
                        if ($rowQty <= 0) {
                            continue;
                        }

                        $whId = (int) $row['warehouse_id'];
                        $warehouse = Warehouse::findOrFail($whId);
                        $locId = ($warehouse->supportsDetailedLocationTracking() && !empty($row['storage_location_id']))
                            ? (int) $row['storage_location_id']
                            : null;
                        $lotNo = !empty($row['lot_number'])
                            ? trim((string) $row['lot_number'])
                            : $this->generateUniqueLotNumber();
                        $qcStatus = !empty($row['qc_status'])
                            ? $row['qc_status']
                            : ($product->qc_required ? 'QC Pending' : 'QC Approved');
                        $availableQty = in_array($qcStatus, ['QC Approved', 'Released'], true) ? $rowQty : 0.0;

                        $stockLot = $this->stockService->inward([
                            'lot_number'          => $lotNo,
                            'product_id'          => $product->id,
                            'warehouse_id'        => $warehouse->id,
                            'storage_location_id' => $locId,
                            'quantity'            => $rowQty,
                            'available_qty'       => $availableQty,
                            'unit_cost'           => (float) ($product->purchase_price ?? 0),
                            'qc_status'           => $qcStatus,
                            'mfg_date'            => !empty($row['mfg_date']) ? $row['mfg_date'] : null,
                            'expiry_date'         => !empty($row['expiry_date']) ? $row['expiry_date'] : null,
                            'source_type'         => 'OPENING_STOCK',
                            'transaction_type'    => 'Opening Stock',
                            'reference_type'      => 'Product',
                            'reference_id'        => $product->id,
                            'reference_no'        => $product->product_code,
                            'remarks'             => "Opening stock on product creation ({$product->product_code}" . ($uomCode ? ", UOM: {$uomCode}" : '') . ')',
                        ]);

                        AuditService::log(
                            'inventory',
                            'opening_stock_entry',
                            $stockLot->lot_number,
                            null,
                            $stockLot->toArray(),
                            "Posted opening stock ({$rowQty}) for product {$product->product_code}"
                        );
                    }
                } catch (\RuntimeException $e) {
                    throw ValidationException::withMessages([
                        'opening_stock_rows' => [$e->getMessage()],
                    ]);
                }
            } elseif ($openingQty > 0) {
                $warehouseId = $this->resolveOpeningWarehouseId($product->product_type, $openingWarehouseId);
                $lotNo = !empty($openingLotNo) ? $openingLotNo : $this->generateUniqueLotNumber();

                $stockLot = $this->stockService->inward([
                    'lot_number'       => $lotNo,
                    'product_id'       => $product->id,
                    'warehouse_id'     => $warehouseId,
                    'quantity'         => $openingQty,
                    'available_qty'    => $openingQty,
                    'unit_cost'        => (float) ($product->purchase_price ?? 0),
                    'qc_status'        => 'Released',
                    'transaction_type' => 'Opening Stock',
                    'reference_type'   => 'Product',
                    'reference_id'     => $product->id,
                    'reference_no'     => $product->product_code,
                    'remarks'          => "Opening stock on product creation ({$product->product_code}" . ($uomCode ? ", UOM: {$uomCode}" : '') . ')',
                ]);

                AuditService::log('inventory', 'opening_stock_entry', $stockLot->lot_number, null, $stockLot->toArray(), "Posted opening stock ({$openingQty}) for product {$product->product_code}");
            }

            return $product;
        });

        if ($request->input('save_action') === 'save_and_new') {
            return redirect()->route('masters.products.create')->with('success', "Product '{$product->name}' created successfully.");
        }

        return redirect()->route('masters.products.index')->with('success', "Product '{$product->name}' created successfully.");
    }

    public function show(Product $product)
    {
        $product->load([
            'category',
            'baseUom',
            'alternateUom',
            'defaultWarehouse',
            'defaultStorageLocation',
            'recipes',
            'stockLots.warehouse',
            'stockLots.storageLocation',
        ]);
        $currentStock = (float) $product->stockLots->where('status', 'Active')->sum('available_qty');
        return view('masters.products.show', compact('product', 'currentStock'));
    }

    public function edit(Product $product)
    {
        $product->load(['baseUom', 'defaultWarehouse', 'defaultStorageLocation', 'stockLots.warehouse', 'stockLots.storageLocation']);
        $categories = ProductCategory::where('status', 'Active')->get();
        $uoms = Uom::dropdownOptions(true, $product->base_uom_id);
        $allUoms = Uom::dropdownOptions(false, $product->alternate_uom_id);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $materialTypeWarehouseMap = $this->buildMaterialTypeWarehouseMap($warehouses);
        $warehouseLocationsMap = $this->buildWarehouseLocationsMap($warehouses);
        $currentStockQty = (float) StockLot::where('product_id', $product->id)
            ->where('status', 'Active')
            ->sum('available_qty');
        $openingLotNo = StockLot::where('product_id', $product->id)
            ->orderBy('id')
            ->value('lot_number');
        $rackOptions = $this->getRackOptions();

        return view('masters.products.edit', compact(
            'product',
            'categories',
            'uoms',
            'allUoms',
            'warehouses',
            'materialTypeWarehouseMap',
            'warehouseLocationsMap',
            'currentStockQty',
            'openingLotNo',
            'rackOptions'
        ));
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        $validated = $request->validated();

        $validated['batch_tracking'] = $request->has('batch_tracking')
            ? $request->boolean('batch_tracking')
            : (bool) $product->batch_tracking;
        $validated['manufacturing_date_required'] = $request->has('manufacturing_date_required')
            ? $request->boolean('manufacturing_date_required')
            : (bool) $product->manufacturing_date_required;
        $validated['expiry_date_required'] = $request->has('expiry_date_required')
            ? $request->boolean('expiry_date_required')
            : (bool) $product->expiry_date_required;
        $validated['qc_required'] = $request->has('qc_required')
            ? $request->boolean('qc_required')
            : (bool) $product->qc_required;
        $validated['is_saleable'] = $request->has('is_saleable')
            ? $request->boolean('is_saleable')
            : (bool) $product->is_saleable;
        $validated['gst_applicable'] = (bool) ($validated['gst_applicable'] ?? ($request->has('gst_applicable')
            ? $request->boolean('gst_applicable')
            : (bool) $product->gst_applicable));
        $validated['cess_applicable'] = $validated['gst_applicable']
            ? (bool) ($validated['cess_applicable'] ?? ($request->has('cess_applicable')
                ? $request->boolean('cess_applicable')
                : (bool) $product->cess_applicable))
            : false;
        if (!$validated['gst_applicable']) {
            $validated['gst_rate'] = 0;
            $validated['cess_rate'] = null;
        } elseif (!$validated['cess_applicable']) {
            $validated['cess_rate'] = null;
        }

        $validated['shelf_life_applicable'] = (bool) ($validated['shelf_life_applicable'] ?? ($request->has('shelf_life_applicable')
            ? $request->boolean('shelf_life_applicable')
            : (bool) $product->shelf_life_applicable));
        if (!$validated['shelf_life_applicable']) {
            $validated['shelf_life'] = null;
        }
        $validated['shelf_life_unit'] = $validated['shelf_life_unit'] ?? ($product->shelf_life_unit ?: 'Months');

        $validated['part_number'] = isset($validated['part_number']) && trim((string) $validated['part_number']) !== ''
            ? trim((string) $validated['part_number'])
            : '0';
        if (array_key_exists('moq', $validated)) {
            $validated['moq'] = $validated['moq'] ?? 0;
        }

        $old = $product->toArray();
        $product->update($validated);
        AuditService::log('masters', $product->product_code, 'update', $old, $product->toArray(), 'Updated product');

        return redirect()->route('masters.products.index')->with('success', "Product '{$product->name}' updated successfully.");
    }

    public function destroy(Product $product)
    {
        if ($product->recipes()->exists() || $product->batches()->exists() || $product->salesOrderItems()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $product->toArray();
            $product->delete();
            AuditService::log('masters', $product->product_code, 'delete', $old, null, 'Deleted product');

            return redirect()->route('masters.products.index')->with('success', "Product deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Product $product)
    {
        $old = $product->status;
        $product->status = ($product->status === 'Active') ? 'Inactive' : 'Active';
        $product->save();

        AuditService::log('masters', $product->product_code, 'status_change', ['status' => $old], ['status' => $product->status], 'Toggled product status');

        return redirect()->back()->with('success', "Product '{$product->name}' status updated to {$product->status}.");
    }

    /**
     * Fetch active Rack locations from the Storage Locations master.
     *
     * @return \Illuminate\Support\Collection<int, StorageLocation>
     */
    protected function getRackOptions()
    {
        return StorageLocation::with(['warehouse', 'locationType'])
            ->where('status', 'Active')
            ->where(function ($q) {
                $q->whereHas('locationType', function ($lt) {
                    $lt->where('code', 'RACK')
                       ->orWhereRaw('LOWER(name) LIKE ?', ['%rack%']);
                })->orWhere(function ($r) {
                    $r->whereNotNull('rack_no')->where('rack_no', '!=', '');
                });
            })
            ->orderBy('warehouse_id')
            ->orderBy('location_code')
            ->get();
    }

    /**
     * Build a map of Material Type => default active Warehouse ID for UI resolution.
     *
     * @param  \Illuminate\Support\Collection<int, Warehouse>  $warehouses
     * @return array<string, int|null>
     */
    protected function buildMaterialTypeWarehouseMap($warehouses): array
    {
        $map = [];
        foreach (array_merge(Product::materialTypes(), ['Standard']) as $type) {
            $whType = Product::resolveWarehouseType($type);
            $wh = $whType ? $warehouses->firstWhere('type', $whType) : null;
            $map[$type] = $wh?->id;
        }
        return $map;
    }

    /**
     * Build Warehouse ID => detailed tracking flag and active inventory-eligible storage locations map.
     *
     * @param  \Illuminate\Support\Collection<int, Warehouse>  $warehouses
     * @return array<int, array{detailed_location_tracking: bool, locations: array<int, array{id: int, label: string, code: string}>}>
     */
    protected function buildWarehouseLocationsMap($warehouses): array
    {
        $whIds = $warehouses->pluck('id')->filter()->values()->all();
        $hasInvCol = Schema::hasColumn('storage_locations', 'is_inventory_storage');
        $grouped = empty($whIds)
            ? collect()
            : StorageLocation::whereIn('warehouse_id', $whIds)
                ->where('status', 'Active')
                ->when($hasInvCol, fn ($q) => $q->where('is_inventory_storage', true))
                ->orderBy('location_code')
                ->get(['id', 'warehouse_id', 'location_code', 'name'])
                ->groupBy('warehouse_id');

        $map = [];
        foreach ($warehouses as $wh) {
            $locs = ($grouped->get($wh->id) ?? collect())
                ->map(fn ($l) => [
                    'id'    => $l->id,
                    'code'  => $l->location_code,
                    'label' => "{$l->location_code} - {$l->name}",
                ])
                ->values()
                ->all();

            $map[$wh->id] = [
                'detailed_location_tracking' => $wh->supportsDetailedLocationTracking(),
                'locations'                  => $locs,
            ];
        }

        return $map;
    }

    protected function resolveOpeningWarehouseId(?string $materialType, ?int $fallbackWarehouseId): int
    {
        $whType = Product::resolveWarehouseType($materialType);
        if ($whType) {
            $whId = Warehouse::where('status', 'Active')->where('type', $whType)->value('id');
            if ($whId) {
                return (int) $whId;
            }
        }
        if ($fallbackWarehouseId) {
            return (int) $fallbackWarehouseId;
        }
        return (int) Warehouse::where('status', 'Active')->value('id');
    }

    protected function generateUniqueSku(): string
    {
        do {
            $code = substr($this->docService->generate('SKU'), 0, 30);
        } while (Product::withTrashed()->where('product_code', $code)->exists());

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
