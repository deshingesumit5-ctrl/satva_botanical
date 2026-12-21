<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryTransactionDetail;
use App\Models\LocationType;
use App\Models\StockLedger;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\StorageLocationAudit;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StorageLocationController extends Controller
{
    private function activeStockExpr(): string
    {
        return "COALESCE(SUM(CASE WHEN stock_lots.available_qty > 0 OR stock_lots.reserved_qty > 0 THEN stock_lots.available_qty + stock_lots.reserved_qty WHEN stock_lots.status = 'Active' AND stock_lots.qc_status IN ('QC Hold', 'QC Pending', 'Pending') AND stock_lots.received_qty > stock_lots.consumed_qty THEN stock_lots.received_qty - stock_lots.consumed_qty ELSE 0 END), 0)";
    }

    private function nonDraftStockTotalsQuery(int|array|null $warehouseIds = null)
    {
        $expr = $this->activeStockExpr();
        $whIds = is_array($warehouseIds) ? array_filter($warehouseIds) : ($warehouseIds ? [$warehouseIds] : []);

        return StockLot::query()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->whereNotNull('stock_lots.storage_location_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->when(!empty($whIds), fn ($q) => $q->whereIn('stock_lots.warehouse_id', $whIds))
            ->groupBy('stock_lots.storage_location_id')
            ->selectRaw("stock_lots.storage_location_id, {$expr} as total_qty");
    }

    public function index(Request $request)
    {
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $selectedWarehouseIds = Warehouse::resolveSelectedFilterIds($request);
        $selectedWarehouseId = count($selectedWarehouseIds) === 1 ? $selectedWarehouseIds[0] : null;
        $stockExpr = $this->activeStockExpr();

        $warehouses = collect();
        $locationTypes = collect();
        $totalWarehouses = 0;
        $totalLocations = 0;
        $activeLocations = 0;
        $inactiveLocations = 0;
        $nonInventoryCount = 0;
        $eligibleLocations = 0;
        $occupiedCount = 0;
        $emptyEligibleCount = 0;
        $partiallyOccupiedCount = 0;
        $fullCount = 0;
        $pendingDependenciesCount = 0;
        $typeBreakdown = collect();

        if (!$isFragment) {
            $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
            $totalWarehouses = Warehouse::count();
            $locationTypes = LocationType::where('status', 'Active')->orderBy('hierarchy_sequence')->orderBy('name')->get();

            $baseQuery = StorageLocation::query()
                ->when(!empty($selectedWarehouseIds), fn ($q) => $q->whereIn('storage_locations.warehouse_id', $selectedWarehouseIds));

            // Single aggregate pass for the 5 status/inventory summary counts
            $summaryAgg = (clone $baseQuery)->selectRaw("
                COUNT(*) AS total_locations,
                SUM(CASE WHEN storage_locations.status = 'Active' THEN 1 ELSE 0 END) AS active_locations,
                SUM(CASE WHEN storage_locations.status = 'Inactive' THEN 1 ELSE 0 END) AS inactive_locations,
                SUM(CASE WHEN storage_locations.is_inventory_storage = FALSE THEN 1 ELSE 0 END) AS non_inventory_count,
                SUM(CASE WHEN storage_locations.status = 'Active' AND storage_locations.is_inventory_storage = TRUE THEN 1 ELSE 0 END) AS eligible_locations
            ")->first();

            $totalLocations = (int) ($summaryAgg->total_locations ?? 0);
            $activeLocations = (int) ($summaryAgg->active_locations ?? 0);
            $inactiveLocations = (int) ($summaryAgg->inactive_locations ?? 0);
            $nonInventoryCount = (int) ($summaryAgg->non_inventory_count ?? 0);
            $eligibleLocations = (int) ($summaryAgg->eligible_locations ?? 0);

            $occupiedLocationIdsQuery = StockLot::query()
                ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                ->whereNotNull('stock_lots.storage_location_id')
                ->where(function ($q) {
                    $q->whereNull('stock_lots.material_id')
                      ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
                })
                ->when(!empty($selectedWarehouseIds), fn ($q) => $q->whereIn('stock_lots.warehouse_id', $selectedWarehouseIds))
                ->groupBy('stock_lots.storage_location_id')
                ->havingRaw("{$stockExpr} > 0")
                ->select('stock_lots.storage_location_id');

            $occupiedCount = (clone $baseQuery)
                ->where('storage_locations.status', 'Active')
                ->where('storage_locations.is_inventory_storage', true)
                ->whereIn('storage_locations.id', $occupiedLocationIdsQuery)
                ->count();
            $emptyEligibleCount = max(0, $eligibleLocations - $occupiedCount);

            $stockTotalsSub = $this->nonDraftStockTotalsQuery($selectedWarehouseIds);

            $fillAgg = (clone $baseQuery)
                ->joinSub($stockTotalsSub, 'st', fn ($j) => $j->on('st.storage_location_id', '=', 'storage_locations.id'))
                ->where('storage_locations.status', 'Active')
                ->where('storage_locations.is_inventory_storage', true)
                ->whereNotNull('storage_locations.capacity')
                ->where('storage_locations.capacity', '>', 0)
                ->where('st.total_qty', '>', 0)
                ->selectRaw("
                    SUM(CASE WHEN st.total_qty < storage_locations.capacity THEN 1 ELSE 0 END) AS partially_occupied_count,
                    SUM(CASE WHEN st.total_qty >= storage_locations.capacity THEN 1 ELSE 0 END) AS full_count
                ")
                ->first();

            $partiallyOccupiedCount = (int) ($fillAgg->partially_occupied_count ?? 0);
            $fullCount = (int) ($fillAgg->full_count ?? 0);

            $pendingDependenciesCount = (clone $baseQuery)
                ->where('storage_locations.status', 'Active')
                ->where(function ($q) use ($occupiedLocationIdsQuery) {
                    $q->whereIn('storage_locations.id', $occupiedLocationIdsQuery)
                        ->orWhereExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('storage_locations as sl_child')
                                ->whereColumn('sl_child.parent_location_id', 'storage_locations.id')
                                ->where('sl_child.status', 'Active')
                                ->whereNull('sl_child.deleted_at');
                        })
                        ->orWhereExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('inventory_reservations as ir')
                                ->whereColumn('ir.storage_location_id', 'storage_locations.id')
                                ->whereIn('ir.status', ['Active', 'Partially Consumed'])
                                ->whereRaw('(ir.reserved_quantity - ir.consumed_quantity - ir.released_quantity) > 0');
                        })
                        ->orWhereExists(function ($sub) {
                            $sub->selectRaw('1')
                                ->from('stock_transfers as stf')
                                ->where(function ($w) {
                                    $w->whereColumn('stf.from_storage_location_id', 'storage_locations.id')
                                      ->orWhereColumn('stf.to_storage_location_id', 'storage_locations.id');
                                })
                                ->whereNotIn('stf.status', ['Posted', 'Completed', 'Cancelled']);
                        });
                })
                ->count();

            // Dynamic counts grouped by LocationType (zero hardcoding)
            $typeBreakdown = StorageLocation::query()
                ->when(!empty($selectedWarehouseIds), fn ($q) => $q->whereIn('storage_locations.warehouse_id', $selectedWarehouseIds))
                ->whereNotNull('storage_locations.location_type_id')
                ->join('location_types', 'location_types.id', '=', 'storage_locations.location_type_id')
                ->groupBy('location_types.id', 'location_types.name', 'location_types.code')
                ->selectRaw('location_types.id, location_types.name, location_types.code, COUNT(storage_locations.id) as total')
                ->orderBy('location_types.name')
                ->get();
        }

        // Filtered List View query
        $listQuery = StorageLocation::with(['warehouse', 'locationType', 'parent', 'capacityUom', 'createdByUser']);

        $this->applyListFilters($listQuery, $request);

        $rawSort = (string) $request->input('sort', 'id');
        $sortDir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        if ($rawSort === 'warehouse_code') {
            $listQuery->leftJoin('warehouses as sort_wh', 'sort_wh.id', '=', 'storage_locations.warehouse_id')
                ->select('storage_locations.*')
                ->orderBy('sort_wh.code', $sortDir)
                ->orderBy('storage_locations.id', $sortDir);
        } elseif ($rawSort === 'warehouse_name') {
            $listQuery->leftJoin('warehouses as sort_wh', 'sort_wh.id', '=', 'storage_locations.warehouse_id')
                ->select('storage_locations.*')
                ->orderBy('sort_wh.name', $sortDir)
                ->orderBy('storage_locations.id', $sortDir);
        } elseif ($rawSort === 'location_type') {
            $listQuery->leftJoin('location_types as sort_lt', 'sort_lt.id', '=', 'storage_locations.location_type_id')
                ->select('storage_locations.*')
                ->orderBy('sort_lt.name', $sortDir)
                ->orderBy('storage_locations.id', $sortDir);
        } else {
            $directSorts = ['id', 'location_code', 'name', 'hierarchy_path', 'is_inventory_storage', 'capacity', 'status', 'created_at'];
            $sortField = in_array($rawSort, $directSorts, true) ? $rawSort : 'id';
            $listQuery->orderBy("storage_locations.{$sortField}", $sortDir);
        }

        $listQuery->withCount('children');

        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));
        $locations = $listQuery->paginate($perPage)->withQueryString();

        // Batch load stock qty for only current page rows
        $pageIds = $locations->pluck('id')->all();
        $stockByLoc = empty($pageIds)
            ? collect()
            : StockLot::query()
                ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                ->whereIn('stock_lots.storage_location_id', $pageIds)
                ->where(function ($q) {
                    $q->whereNull('stock_lots.material_id')
                      ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
                })
                ->groupBy('stock_lots.storage_location_id')
                ->selectRaw("stock_lots.storage_location_id, {$stockExpr} as total_qty")
                ->pluck('total_qty', 'stock_lots.storage_location_id');

        return view('masters.locations.index', compact(
            'locations',
            'warehouses',
            'locationTypes',
            'selectedWarehouseId',
            'selectedWarehouseIds',
            'totalWarehouses',
            'totalLocations',
            'activeLocations',
            'inactiveLocations',
            'occupiedCount',
            'partiallyOccupiedCount',
            'fullCount',
            'emptyEligibleCount',
            'nonInventoryCount',
            'pendingDependenciesCount',
            'typeBreakdown',
            'stockByLoc'
        ));
    }

    public function treeNodes(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        if (!$warehouseId) {
            return response()->json(['nodes' => [], 'has_more' => false]);
        }

        $parentId = $request->input('parent_id');
        $ensureId = $request->filled('ensure_id') ? (int) $request->input('ensure_id') : null;
        $page = max(1, (int) $request->input('page', 1));
        $limit = 100;

        $query = StorageLocation::with(['locationType:id,name,code', 'capacityUom:id,uom_code'])
            ->withCount('children')
            ->where('warehouse_id', $warehouseId)
            ->when($parentId, fn ($q) => $q->where('parent_location_id', $parentId), fn ($q) => $q->whereNull('parent_location_id'))
            ->orderBy('location_code');

        $total = $query->count();
        $rows = $query->skip(($page - 1) * $limit)->take($limit)->get();

        if ($page === 1 && $ensureId && !$rows->contains('id', $ensureId)) {
            $extra = StorageLocation::with(['locationType:id,name,code', 'capacityUom:id,uom_code'])
                ->withCount('children')
                ->where('warehouse_id', $warehouseId)
                ->when($parentId, fn ($q) => $q->where('parent_location_id', $parentId), fn ($q) => $q->whereNull('parent_location_id'))
                ->where('id', $ensureId)
                ->first();
            if ($extra) {
                $rows->push($extra);
            }
        }

        $ids = $rows->pluck('id')->all();
        $stockExpr = $this->activeStockExpr();
        $stockByLoc = empty($ids)
            ? collect()
            : StockLot::query()
                ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                ->whereIn('stock_lots.storage_location_id', $ids)
                ->where(function ($q) {
                    $q->whereNull('stock_lots.material_id')
                      ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
                })
                ->groupBy('stock_lots.storage_location_id')
                ->selectRaw("stock_lots.storage_location_id, {$stockExpr} as total_qty")
                ->pluck('total_qty', 'stock_lots.storage_location_id');

        $nodes = $rows->map(function ($r) use ($stockByLoc) {
            $qty = (float) ($stockByLoc[$r->id] ?? 0);
            $occStatus = $r->inventoryStatusLabel($qty);
            return [
                'id'                   => $r->id,
                'location_code'        => $r->location_code,
                'name'                 => $r->name,
                'type_name'            => $r->locationType?->name ?? 'General',
                'children_count'       => (int) $r->children_count,
                'is_inventory_storage' => (bool) $r->is_inventory_storage,
                'occupied'             => $r->is_inventory_storage && $qty > 0,
                'occupancy_status'     => $occStatus,
                'occupancy_qty'        => round($qty, 4),
                'status'               => $r->status,
                'show_url'             => route('masters.locations.show', $r),
            ];
        });

        return response()->json([
            'nodes'     => $nodes->values(),
            'has_more'  => ($page * $limit) < $total,
            'next_page' => $page + 1,
            'total'     => $total,
        ]);
    }

    public function treeSearch(Request $request)
    {
        $warehouseId = (int) $request->input('warehouse_id');
        $q = trim((string) $request->input('q'));

        if (!$warehouseId || $q === '') {
            return response()->json(['matches' => []]);
        }

        $hits = StorageLocation::with('locationType:id,name')
            ->where('warehouse_id', $warehouseId)
            ->where(function ($sq) use ($q) {
                $sq->whereLike('location_code', "%{$q}%")
                   ->orWhereLike('name', "%{$q}%");
            })
            ->orderBy('location_code')
            ->limit(20)
            ->get(['id', 'location_code', 'name', 'parent_location_id', 'location_type_id', 'hierarchy_path', 'status']);

        $parentCache = [];
        $matches = $hits->map(function ($hit) use (&$parentCache) {
            $pathIds = [];
            $curId = $hit->id;
            $parentId = $hit->parent_location_id;
            $visited = [$curId];
            $pathIds[] = $curId;

            $steps = 0;
            while ($parentId && $steps < 15) {
                if (in_array($parentId, $visited, true)) {
                    break;
                }
                $visited[] = $parentId;
                array_unshift($pathIds, $parentId);
                if (!array_key_exists($parentId, $parentCache)) {
                    $parentCache[$parentId] = StorageLocation::where('id', $parentId)->value('parent_location_id');
                }
                $parentId = $parentCache[$parentId];
                $steps++;
            }

            return [
                'id'             => $hit->id,
                'location_code'  => $hit->location_code,
                'name'           => $hit->name,
                'type_name'      => $hit->locationType?->name ?? 'General',
                'hierarchy_path' => $hit->hierarchy_path ?: $hit->location_code,
                'status'         => $hit->status,
                'path_ids'       => $pathIds,
                'show_url'       => route('masters.locations.show', $hit),
            ];
        })->values();

        return response()->json(['matches' => $matches]);
    }

    public function create(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')
            ->where('detailed_location_tracking', true)
            ->orderBy('name')
            ->get();
        $locationTypes = LocationType::where('status', 'Active')->orderBy('hierarchy_sequence')->orderBy('name')->get();
        $uoms = Uom::where('status', 'Active')->orderBy('uom_name')->get();

        $selectedParentId = $request->input('parent_location_id');
        $parentLoc = $selectedParentId ? StorageLocation::with(['locationType', 'warehouse'])->find($selectedParentId) : null;

        $requestedWhId = $request->input('warehouse_id');
        if ($parentLoc && $warehouses->contains('id', $parentLoc->warehouse_id)) {
            $selectedWhId = $parentLoc->warehouse_id;
        } elseif ($requestedWhId && $warehouses->contains('id', (int) $requestedWhId)) {
            $selectedWhId = (int) $requestedWhId;
        } else {
            $selectedWhId = $warehouses->first()?->id;
        }

        $selectedTypeId = old('location_type_id', $request->input('location_type_id'));
        $selectedType = $selectedTypeId ? $locationTypes->firstWhere('id', (int) $selectedTypeId) : null;

        $parentCandidates = collect();
        if ($selectedWhId) {
            $whObj = $warehouses->firstWhere('id', (int) $selectedWhId);
            $expectedParentTypeId = null;
            $isRootOnly = false;
            if ($whObj && $selectedType) {
                $rule = $this->resolveExpectedParentTypeRule($whObj, $selectedType);
                $expectedParentTypeId = $rule['expected_parent_type_id'];
                $isRootOnly = ($expectedParentTypeId === null);
            }

            if (!$isRootOnly) {
                $pQuery = StorageLocation::with('locationType:id,name')
                    ->where('warehouse_id', $selectedWhId)
                    ->where('status', 'Active')
                    ->when($expectedParentTypeId, function ($q) use ($expectedParentTypeId) {
                        $q->where('location_type_id', $expectedParentTypeId)
                          ->whereHas('locationType', fn ($lt) => $lt->where('can_have_children', true));
                    }, function ($q) {
                        $q->where(fn ($sq) => $sq->whereNull('location_type_id')->orWhereHas('locationType', fn ($lt) => $lt->where('can_have_children', true)));
                    })
                    ->orderBy('location_code')
                    ->limit(150);

                $parentCandidates = $pQuery->get(['id', 'location_code', 'name', 'location_type_id']);
                if ($parentLoc && (int) $parentLoc->warehouse_id === (int) $selectedWhId && !$parentCandidates->contains('id', $parentLoc->id)) {
                    $parentCandidates->prepend($parentLoc);
                }
            }
        }

        $location = new StorageLocation([
            'warehouse_id'         => $selectedWhId,
            'location_type_id'     => $selectedType?->id,
            'parent_location_id'   => ($parentLoc && (int) $parentLoc->warehouse_id === (int) $selectedWhId) ? $parentLoc->id : null,
            'is_inventory_storage' => $selectedType ? (bool) $selectedType->allow_inventory_storage : true,
            'status'               => 'Active',
        ]);

        return view('masters.locations.create', compact(
            'location',
            'warehouses',
            'locationTypes',
            'parentCandidates',
            'uoms',
            'parentLoc'
        ));
    }

    public function store(Request $request)
    {
        if ($request->has('location_code')) {
            $request->merge(['location_code' => trim((string) $request->input('location_code'))]);
        }
        if ($request->has('capacity') && trim((string) $request->input('capacity')) === '') {
            $request->merge(['capacity' => null, 'capacity_uom_id' => null]);
        }

        $warehouseId = (int) $request->input('warehouse_id');
        $validated = $request->validate([
            'warehouse_id'         => 'required|exists:warehouses,id',
            'location_type_id'     => 'required|exists:location_types,id',
            'parent_location_id'   => 'nullable|exists:storage_locations,id',
            'location_code'        => [
                'required',
                'string',
                'max:150',
                Rule::unique('storage_locations', 'location_code')->where(fn ($q) => $q->where('warehouse_id', $warehouseId)),
            ],
            'name'                 => 'required|string|max:150',
            'rack_no'              => 'nullable|string|max:30',
            'bin_no'               => 'nullable|string|max:30',
            'capacity'             => 'nullable|numeric|min:0',
            'capacity_uom_id'      => 'required_with:capacity|nullable|exists:uoms,id',
            'is_inventory_storage' => 'required|boolean',
            'description'          => 'nullable|string|max:1000',
            'remarks'              => 'nullable|string|max:1000',
            'status'               => 'required|in:Active,Inactive',
        ]);

        $warehouse = Warehouse::findOrFail($warehouseId);
        if ($warehouse->status !== 'Active') {
            return back()->withInput()->withErrors(['warehouse_id' => 'Only Active Warehouses can accept new storage locations.']);
        }
        if (!$warehouse->supportsDetailedLocationTracking()) {
            return back()->withInput()->withErrors(['warehouse_id' => "Warehouse '{$warehouse->name}' must have Detailed Location Tracking enabled."]);
        }

        $locType = LocationType::findOrFail($validated['location_type_id']);
        if ($locType->status !== 'Active') {
            return back()->withInput()->withErrors(['location_type_id' => 'Selected Location Type must be Active.']);
        }

        $rule = $this->resolveExpectedParentTypeRule($warehouse, $locType);
        $expectedParentTypeId = $rule['expected_parent_type_id'];
        $expectedParentType = $rule['expected_parent_type'];

        if ($expectedParentTypeId !== null && empty($validated['parent_location_id'])) {
            $expectedName = $expectedParentType?->name ?? 'Parent Location';
            return back()->withInput()->withErrors([
                'parent_location_id' => "Parent Location ({$expectedName}) is required for Location Type '{$locType->name}'.",
            ]);
        }

        $parent = null;
        if (!empty($validated['parent_location_id'])) {
            $parent = StorageLocation::with('locationType')->findOrFail($validated['parent_location_id']);
            if ((int) $parent->warehouse_id !== $warehouse->id) {
                return back()->withInput()->withErrors(['parent_location_id' => 'Parent Location must belong to the selected Warehouse.']);
            }
            if ($parent->status !== 'Active') {
                return back()->withInput()->withErrors(['parent_location_id' => 'Inactive parent locations cannot accept new active child locations.']);
            }
            if ($parent->locationType && !$parent->locationType->can_have_children) {
                return back()->withInput()->withErrors(['parent_location_id' => "Parent '{$parent->location_code}' does not permit child locations."]);
            }

            if ($expectedParentTypeId === null) {
                return back()->withInput()->withErrors([
                    'parent_location_id' => "Location Type '{$locType->name}' is configured at Warehouse Root level and cannot have a parent location.",
                ]);
            }

            if ((int) $parent->location_type_id !== $expectedParentTypeId) {
                $expectedName = $expectedParentType?->name ?? ('Type #' . $expectedParentTypeId);
                $actualName = $parent->locationType?->name ?? 'Unclassified';
                return back()->withInput()->withErrors([
                    'parent_location_id' => "Parent '{$parent->location_code}' ({$actualName}) is incompatible with '{$locType->name}'. Expected parent type: {$expectedName}.",
                ]);
            }
        }

        if (!$locType->allow_multiple_children) {
            $dupUnderParent = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('location_type_id', $locType->id)
                ->when($parent, fn ($q) => $q->where('parent_location_id', $parent->id), fn ($q) => $q->whereNull('parent_location_id'))
                ->exists();
            if ($dupUnderParent) {
                return back()->withInput()->withErrors(['location_type_id' => "Location Type '{$locType->name}' allows only one child under this parent."]);
            }
        }

        $allowInv = (bool) $validated['is_inventory_storage'];
        if ($allowInv && !$locType->allow_inventory_storage) {
            return back()->withInput()->withErrors([
                'is_inventory_storage' => "Location Type '{$locType->name}' does not permit inventory storage.",
            ]);
        }

        $code = trim((string) $validated['location_code']);
        $hierarchyPath = ($parent ? ($parent->hierarchy_path ?: $parent->location_code) : $warehouse->code) . ' > ' . $code;
        $capacity = (array_key_exists('capacity', $validated) && $validated['capacity'] !== null && $validated['capacity'] !== '')
            ? $validated['capacity']
            : null;
        $capacityUomId = $capacity !== null ? ($validated['capacity_uom_id'] ?? null) : null;

        $location = DB::transaction(function () use ($validated, $warehouse, $locType, $parent, $code, $hierarchyPath, $allowInv, $capacity, $capacityUomId) {
            $loc = StorageLocation::create([
                'location_code'        => $code,
                'name'                 => $validated['name'],
                'warehouse_id'         => $warehouse->id,
                'location_type_id'     => $locType->id,
                'parent_location_id'   => $parent?->id,
                'creation_type'        => 'Manual',
                'hierarchy_path'       => $hierarchyPath,
                'is_inventory_storage' => $allowInv,
                'rack_no'              => $validated['rack_no'] ?? null,
                'bin_no'               => $validated['bin_no'] ?? null,
                'capacity'             => $capacity,
                'capacity_uom_id'      => $capacityUomId,
                'description'          => $validated['description'] ?? null,
                'remarks'              => $validated['remarks'] ?? null,
                'status'               => $validated['status'],
                'created_by'           => auth()->id(),
                'updated_by'           => auth()->id(),
            ]);

            StorageLocationAudit::create([
                'storage_location_id' => $loc->id,
                'action_type'         => 'Create',
                'field_name'          => 'location_code',
                'previous_value'      => null,
                'updated_value'       => json_encode([
                    'location_code'        => $loc->location_code,
                    'name'                 => $loc->name,
                    'location_type_id'     => $loc->location_type_id,
                    'parent_location_id'   => $loc->parent_location_id,
                    'is_inventory_storage' => $loc->is_inventory_storage,
                    'status'               => $loc->status,
                ]),
                'reason'              => 'Manual creation',
                'reference_id'        => $loc->location_code,
                'modified_by'         => auth()->id(),
                'modified_at'         => now(),
            ]);

            AuditService::log('masters', 'create', $loc->location_code, null, $loc->toArray(), 'Created storage location');

            return $loc;
        });

        return redirect()->route('masters.locations.index', ['warehouse_id' => $location->warehouse_id])
            ->with('success', "Storage Location '{$location->location_code}' created successfully.");
    }

    public function show(StorageLocation $location)
    {
        $location->load([
            'warehouse',
            'locationType',
            'parent',
            'structure',
            'generationLog',
            'capacityUom',
            'createdByUser',
            'updatedByUser',
            'audits.modifiedByUser',
        ]);

        $children = $location->children()
            ->with(['locationType', 'capacityUom'])
            ->withCount('children')
            ->paginate(25, ['*'], 'children_page')
            ->withQueryString();

        $childIds = $children->pluck('id')->all();
        $stockExpr = $this->activeStockExpr();
        $childStockByLoc = empty($childIds)
            ? collect()
            : StockLot::query()
                ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                ->whereIn('stock_lots.storage_location_id', $childIds)
                ->where(function ($q) {
                    $q->whereNull('stock_lots.material_id')
                      ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
                })
                ->groupBy('stock_lots.storage_location_id')
                ->selectRaw("stock_lots.storage_location_id, {$stockExpr} as total_qty")
                ->pluck('total_qty', 'stock_lots.storage_location_id');

        $occupancy = $location->occupancySummary();
        $pendingDependencies = $location->deactivationBlockers(false);

        $lots = $location->stockLots()
            ->with(['material.baseUom', 'material.category', 'product.baseUom', 'product.category', 'supplier', 'grn'])
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)
                  ->orWhere('stock_lots.reserved_qty', '>', 0)
                  ->orWhere(function ($qc) {
                      $qc->where('stock_lots.status', 'Active')
                          ->whereIn('stock_lots.qc_status', ['QC Hold', 'QC Pending', 'Pending'])
                          ->whereRaw('stock_lots.received_qty > stock_lots.consumed_qty');
                  });
            })
            ->select('stock_lots.*')
            ->get();

        $lotIds = $lots->pluck('id')->all();
        $balancesByLot = empty($lotIds)
            ? collect()
            : InventoryLocationBalance::where('storage_location_id', $location->id)
                ->whereIn('stock_lot_id', $lotIds)
                ->get()
                ->keyBy('stock_lot_id');

        $lastTxByLot = empty($lotIds)
            ? collect()
            : InventoryTransactionDetail::query()
                ->join('inventory_transactions', 'inventory_transactions.id', '=', 'inventory_transaction_details.inventory_transaction_id')
                ->where('inventory_transaction_details.storage_location_id', $location->id)
                ->whereIn('inventory_transaction_details.stock_lot_id', $lotIds)
                ->groupBy('inventory_transaction_details.stock_lot_id')
                ->selectRaw('inventory_transaction_details.stock_lot_id, MAX(inventory_transactions.transaction_date) as last_tx_at')
                ->pluck('last_tx_at', 'inventory_transaction_details.stock_lot_id');

        $activeStructure = $location->warehouse
            ? WarehouseLocationStructure::with('activeDetails.locationType')
                ->where('warehouse_id', $location->warehouse_id)
                ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
                ->orderByDesc('version_number')
                ->first()
            : null;

        return view('masters.locations.show', compact(
            'location',
            'children',
            'childStockByLoc',
            'occupancy',
            'pendingDependencies',
            'lots',
            'balancesByLot',
            'lastTxByLot',
            'activeStructure'
        ));
    }

    public function edit(StorageLocation $location)
    {
        if (request()->wantsJson()) {
            return response()->json($location);
        }

        $location->load(['warehouse', 'locationType', 'parent', 'capacityUom']);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $uoms = Uom::dropdownOptions(false, $location->capacity_uom_id);

        return view('masters.locations.edit', compact('location', 'warehouses', 'uoms'));
    }

    public function update(Request $request, StorageLocation $location)
    {
        if ($request->has('zone') && !$request->has('rack_no')) {
            $request->merge(['rack_no' => $request->input('zone')]);
        }
        if ($request->has('capacity') && trim((string) $request->input('capacity')) === '') {
            $request->merge(['capacity' => null, 'capacity_uom_id' => null]);
        }

        // Disallow modifying restricted structural fields through normal edit (Section 10.2 & 10.3)
        if ($request->filled('warehouse_id') && (int) $request->input('warehouse_id') !== (int) $location->warehouse_id) {
            return back()->withInput()->withErrors(['warehouse_id' => 'Warehouse cannot be reassigned through Edit.']);
        }
        if ($request->filled('location_type_id') && (int) $request->input('location_type_id') !== (int) $location->location_type_id) {
            return back()->withInput()->withErrors(['location_type_id' => 'Location Type cannot be modified through Edit.']);
        }
        if ($request->has('parent_location_id') && (int) ($request->input('parent_location_id') ?: 0) !== (int) ($location->parent_location_id ?: 0)) {
            return back()->withInput()->withErrors(['parent_location_id' => 'Parent Location cannot be changed through normal Edit.']);
        }
        if ($request->filled('location_code') && trim((string) $request->input('location_code')) !== (string) $location->location_code) {
            return back()->withInput()->withErrors(['location_code' => 'Location Code cannot be modified through normal Edit.']);
        }

        $validated = $request->validate([
            'name'                => 'required|string|max:150',
            'rack_no'             => 'nullable|string|max:30',
            'bin_no'              => 'nullable|string|max:30',
            'capacity'            => 'nullable|numeric|min:0',
            'capacity_uom_id'     => 'required_with:capacity|nullable|exists:uoms,id',
            'description'         => 'nullable|string|max:1000',
            'remarks'             => 'nullable|string|max:1000',
            'status'              => 'required|in:Active,Inactive',
            'deactivation_reason' => 'nullable|string|max:500',
        ]);

        $newCapacity = (array_key_exists('capacity', $validated) && $validated['capacity'] !== null && $validated['capacity'] !== '')
            ? (float) $validated['capacity']
            : null;
        if ($newCapacity !== null) {
            $activeStock = $location->activeStockBalance();
            if ($activeStock > 0 && $newCapacity < $activeStock) {
                return back()->withInput()->withErrors([
                    'capacity' => "Configured Capacity ({$newCapacity}) cannot be reduced below current active stock balance ({$activeStock}).",
                ]);
            }
        }

        if ($location->status === 'Active' && $validated['status'] === 'Inactive') {
            if (trim((string) ($validated['deactivation_reason'] ?? '')) === '') {
                return back()->withInput()->withErrors([
                    'deactivation_reason' => 'Deactivation Reason is required when switching status to Inactive.',
                ]);
            }
            $blockers = $location->deactivationBlockers();
            if (!empty($blockers)) {
                return back()->withInput()->withErrors(['status' => implode(' ', $blockers)]);
            }
        } elseif ($location->status === 'Inactive' && $validated['status'] === 'Active') {
            $actBlockers = $location->activationBlockers();
            if (!empty($actBlockers)) {
                return back()->withInput()->withErrors(['status' => implode(' ', $actBlockers)]);
            }
        }

        $old = $location->toArray();
        $hasCapacityInput = array_key_exists('capacity', $validated);
        $capacityVal = $hasCapacityInput
            ? ($newCapacity !== null ? $validated['capacity'] : null)
            : $location->capacity;
        $capacityUomId = $hasCapacityInput
            ? ($newCapacity !== null ? ($validated['capacity_uom_id'] ?? null) : null)
            : (array_key_exists('capacity_uom_id', $validated) ? $validated['capacity_uom_id'] : $location->capacity_uom_id);
        $isSwitchingInactive = $location->status === 'Active' && $validated['status'] === 'Inactive';
        $isSwitchingActive = $location->status === 'Inactive' && $validated['status'] === 'Active';

        DB::transaction(function () use ($location, $validated, $capacityVal, $capacityUomId, $isSwitchingInactive, $isSwitchingActive, $old) {
            $location->update([
                'name'                => $validated['name'],
                'rack_no'             => array_key_exists('rack_no', $validated) ? $validated['rack_no'] : $location->rack_no,
                'bin_no'              => array_key_exists('bin_no', $validated) ? $validated['bin_no'] : $location->bin_no,
                'capacity'            => $capacityVal,
                'capacity_uom_id'     => $capacityUomId,
                'description'         => array_key_exists('description', $validated) ? $validated['description'] : $location->description,
                'remarks'             => array_key_exists('remarks', $validated) ? $validated['remarks'] : $location->remarks,
                'status'              => $validated['status'],
                'deactivation_reason' => $validated['status'] === 'Inactive'
                    ? (($validated['deactivation_reason'] ?? null) ?: $location->deactivation_reason)
                    : null,
                'deactivated_by'      => $validated['status'] === 'Inactive'
                    ? ($isSwitchingInactive ? auth()->id() : $location->deactivated_by)
                    : null,
                'deactivated_at'      => $validated['status'] === 'Inactive'
                    ? ($isSwitchingInactive ? now() : $location->deactivated_at)
                    : null,
                'updated_by'          => auth()->id(),
            ]);

            $fresh = $location->fresh();
            $trackedFields = [
                'name'            => [$old['name'] ?? null, $fresh->name],
                'capacity'        => [isset($old['capacity']) ? (string) (float) $old['capacity'] : null, $fresh->capacity !== null ? (string) (float) $fresh->capacity : null],
                'capacity_uom_id' => [$old['capacity_uom_id'] ?? null, $fresh->capacity_uom_id],
                'remarks'         => [$old['remarks'] ?? null, $fresh->remarks],
                'status'          => [$old['status'] ?? null, $fresh->status],
            ];

            $reason = $isSwitchingInactive
                ? trim((string) $validated['deactivation_reason'])
                : ($isSwitchingActive ? 'Activated via edit' : 'Location updated');

            $loggedAny = false;
            foreach ($trackedFields as $fieldName => [$oldVal, $newVal]) {
                if ((string) ($oldVal ?? '') === (string) ($newVal ?? '')) {
                    continue;
                }
                $actionType = 'Update';
                if ($fieldName === 'status') {
                    $actionType = $newVal === 'Inactive' ? 'Deactivate' : 'Activate';
                }
                StorageLocationAudit::create([
                    'storage_location_id' => $location->id,
                    'action_type'         => $actionType,
                    'field_name'          => $fieldName,
                    'previous_value'      => $oldVal !== null ? (string) $oldVal : null,
                    'updated_value'       => $newVal !== null ? (string) $newVal : null,
                    'reason'              => $reason,
                    'reference_id'        => $location->location_code,
                    'modified_by'         => auth()->id(),
                    'modified_at'         => now(),
                ]);
                $loggedAny = true;
            }

            if (!$loggedAny) {
                StorageLocationAudit::create([
                    'storage_location_id' => $location->id,
                    'action_type'         => 'Update',
                    'field_name'          => 'record',
                    'previous_value'      => json_encode(['name' => $old['name'], 'status' => $old['status'], 'capacity' => $old['capacity'] ?? null]),
                    'updated_value'       => json_encode(['name' => $fresh->name, 'status' => $fresh->status, 'capacity' => $fresh->capacity]),
                    'reason'              => $reason,
                    'reference_id'        => $location->location_code,
                    'modified_by'         => auth()->id(),
                    'modified_at'         => now(),
                ]);
            }

            AuditService::log('masters', 'update', $location->location_code, $old, $fresh->toArray(), 'Updated storage location');
        });

        return redirect()->route('masters.locations.index', ['warehouse_id' => $location->warehouse_id])
            ->with('success', "Storage Location '{$location->location_code}' updated successfully.");
    }

    public function destroy(StorageLocation $location)
    {
        if ($location->stockLots()->exists() || $location->children()->exists() || StockLedger::where('storage_location_id', $location->id)->exists()) {
            return back()->with('error', "This record is already used or has child locations and cannot be deleted. Deactivate it instead.");
        }

        try {
            $old = $location->toArray();
            $location->delete();
            AuditService::log('masters', 'delete', $location->location_code, $old, null, 'Deleted storage location');

            return redirect()->route('masters.locations.index')->with('success', "Storage Location deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. Deactivate it instead.");
        }
    }

    public function toggleStatus(Request $request, StorageLocation $location)
    {
        $old = $location->status;
        $target = ($old === 'Active') ? 'Inactive' : 'Active';

        if ($target === 'Inactive') {
            $reason = trim((string) $request->input('deactivation_reason', ''));
            if ($request->has('deactivation_reason') && $reason === '') {
                return back()->with('error', 'Deactivation Reason is mandatory.');
            }
            $reason = $reason ?: 'Deactivated via status toggle';

            $cascade = $request->boolean('deactivate_descendants');
            $blockers = $location->deactivationBlockers($cascade);
            if (!empty($blockers)) {
                return back()->with('error', 'Cannot deactivate location: ' . implode(' ', $blockers));
            }

            if ($cascade) {
                $descendants = $this->collectDescendantIds($location->id);
                if (!empty($descendants)) {
                    $invBlocked = StockLot::whereIn('storage_location_id', $descendants)
                        ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                        ->where(fn ($q) => $q->whereNull('stock_lots.material_id')->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'"))
                        ->where(fn ($q) => $q->where('available_qty', '>', 0)->orWhere('reserved_qty', '>', 0))
                        ->exists();
                    if ($invBlocked) {
                        return back()->with('error', 'Cannot cascade deactivate: one or more descendant locations hold active stock.');
                    }
                    $activeDescIds = StorageLocation::whereIn('id', $descendants)->where('status', 'Active')->pluck('id')->all();
                    if (!empty($activeDescIds)) {
                        StorageLocation::whereIn('id', $activeDescIds)->update([
                            'status'              => 'Inactive',
                            'deactivation_reason' => $reason,
                            'deactivated_by'      => auth()->id(),
                            'deactivated_at'      => now(),
                            'updated_by'          => auth()->id(),
                        ]);
                        $now = now();
                        $auditRows = array_map(fn ($descId) => [
                            'storage_location_id' => $descId,
                            'action_type'         => 'Deactivate',
                            'field_name'          => 'status',
                            'previous_value'      => 'Active',
                            'updated_value'       => 'Inactive',
                            'reason'              => $reason . ' (Cascade from ' . $location->location_code . ')',
                            'reference_id'        => $location->location_code,
                            'modified_by'         => auth()->id(),
                            'modified_at'         => $now,
                        ], $activeDescIds);
                        StorageLocationAudit::insert($auditRows);
                    }
                }
            }

            $location->update([
                'status'              => 'Inactive',
                'deactivation_reason' => $reason,
                'deactivated_by'      => auth()->id(),
                'deactivated_at'      => now(),
                'updated_by'          => auth()->id(),
            ]);
        } else {
            $blockers = $location->activationBlockers();
            if (!empty($blockers)) {
                return back()->with('error', 'Cannot activate location: ' . implode(' ', $blockers));
            }
            $location->update([
                'status'              => 'Active',
                'deactivation_reason' => null,
                'deactivated_by'      => null,
                'deactivated_at'      => null,
                'updated_by'          => auth()->id(),
            ]);
            $reason = 'Activated location';
        }

        StorageLocationAudit::create([
            'storage_location_id' => $location->id,
            'action_type'         => $target === 'Inactive' ? 'Deactivate' : 'Activate',
            'field_name'          => 'status',
            'previous_value'      => $old,
            'updated_value'       => $target,
            'reason'              => $reason,
            'reference_id'        => $location->location_code,
            'modified_by'         => auth()->id(),
            'modified_at'         => now(),
        ]);

        AuditService::log('masters', 'status_change', $location->location_code, ['status' => $old], ['status' => $target], $reason);

        return redirect()->back()->with('success', "Location '{$location->location_code}' status updated to {$target}.");
    }

    public function bulkAction(Request $request)
    {
        $validated = $request->validate([
            'action'              => 'required|in:activate,deactivate',
            'location_ids'        => 'required|array|min:1',
            'location_ids.*'      => 'integer|exists:storage_locations,id',
            'deactivation_reason' => 'nullable|string|max:500',
        ]);

        $action = $validated['action'];
        $reason = trim((string) ($validated['deactivation_reason'] ?? ''));
        if ($action === 'deactivate' && $reason === '') {
            return back()->with('error', 'Deactivation Reason is required for bulk deactivation.');
        }

        $locations = StorageLocation::with(['warehouse', 'parent', 'locationType'])
            ->whereIn('id', $validated['location_ids'])
            ->get();

        $succeeded = 0;
        $skipped = [];

        foreach ($locations as $loc) {
            $prevStatus = $loc->status;
            if ($action === 'deactivate') {
                $blockers = $loc->deactivationBlockers();
                if (!empty($blockers)) {
                    $skipped[] = "{$loc->location_code}: " . implode(' ', $blockers);
                    continue;
                }
                $loc->update([
                    'status'              => 'Inactive',
                    'deactivation_reason' => $reason,
                    'deactivated_by'      => auth()->id(),
                    'deactivated_at'      => now(),
                    'updated_by'          => auth()->id(),
                ]);
            } else {
                $blockers = $loc->activationBlockers();
                if (!empty($blockers)) {
                    $skipped[] = "{$loc->location_code}: " . implode(' ', $blockers);
                    continue;
                }
                $loc->update([
                    'status'              => 'Active',
                    'deactivation_reason' => null,
                    'deactivated_by'      => null,
                    'deactivated_at'      => null,
                    'updated_by'          => auth()->id(),
                ]);
            }

            StorageLocationAudit::create([
                'storage_location_id' => $loc->id,
                'action_type'         => $action === 'deactivate' ? 'Bulk Deactivate' : 'Bulk Activate',
                'field_name'          => 'status',
                'previous_value'      => $prevStatus,
                'updated_value'       => $action === 'deactivate' ? 'Inactive' : 'Active',
                'reason'              => $reason ?: 'Bulk activation',
                'reference_id'        => $loc->location_code,
                'modified_by'         => auth()->id(),
                'modified_at'         => now(),
            ]);
            $succeeded++;
        }

        $msg = "Bulk action processed: {$succeeded} updated" . (count($skipped) > 0 ? ', ' . count($skipped) . ' skipped (' . implode('; ', array_slice($skipped, 0, 3)) . ').' : '.');

        return redirect()->back()->with($succeeded > 0 ? 'success' : 'error', $msg);
    }

    public function exportCsv(Request $request)
    {
        $query = StorageLocation::with(['warehouse:id,code,name', 'locationType:id,name', 'parent:id,location_code', 'capacityUom:id,uom_code', 'createdByUser:id,name']);
        $this->applyListFilters($query, $request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Location ID', 'Warehouse Code', 'Warehouse Name', 'Location Code', 'Location Name',
                'Location Type', 'Parent Location', 'Hierarchy Path', 'Inventory Storage Allowed',
                'Capacity', 'Capacity UOM', 'Creation Type', 'Status', 'Created Date', 'Created By',
            ]);
            $query->orderBy('storage_locations.id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id,
                        $r->warehouse?->code ?? '-',
                        $r->warehouse?->name ?? '-',
                        $r->location_code,
                        $r->name,
                        $r->locationType?->name ?? '-',
                        $r->parent?->location_code ?? 'Warehouse Root',
                        $r->full_hierarchy,
                        $r->is_inventory_storage ? 'Yes' : 'No',
                        $r->capacity !== null ? (float) $r->capacity : '',
                        $r->capacityUom?->uom_code ?? '',
                        $r->creation_type ?? 'Manual',
                        $r->status,
                        $r->created_at?->format('Y-m-d H:i:s'),
                        $r->createdByUser?->name ?? 'System',
                    ]);
                }
            });
            fclose($out);
        }, 'storage-locations-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function parentCandidates(Request $request, Warehouse $warehouse)
    {
        $search = trim((string) $request->input('q'));
        $selectedParentId = $request->filled('selected_parent_id') ? (int) $request->input('selected_parent_id') : null;
        $locType = $request->filled('location_type_id') ? LocationType::find((int) $request->input('location_type_id')) : null;

        $expectedParentTypeId = null;
        $expectedParentType = null;
        $isRootOnly = false;
        $rule = null;

        if ($locType) {
            $rule = $this->resolveExpectedParentTypeRule($warehouse, $locType);
            $expectedParentTypeId = $rule['expected_parent_type_id'];
            $expectedParentType = $rule['expected_parent_type'];
            $isRootOnly = ($expectedParentTypeId === null);
        } elseif ($request->filled('parent_location_type_id')) {
            $expectedParentTypeId = (int) $request->input('parent_location_type_id');
            $expectedParentType = LocationType::find($expectedParentTypeId);
        }

        $rows = collect();
        if (!$isRootOnly) {
            $query = StorageLocation::with('locationType:id,name')
                ->where('warehouse_id', $warehouse->id)
                ->where('status', 'Active')
                ->when($expectedParentTypeId !== null, function ($q) use ($expectedParentTypeId) {
                    $q->where('location_type_id', $expectedParentTypeId)
                      ->whereHas('locationType', fn ($lt) => $lt->where('can_have_children', true));
                }, function ($q) {
                    $q->where(fn ($sq) => $sq->whereNull('location_type_id')->orWhereHas('locationType', fn ($lt) => $lt->where('can_have_children', true)));
                })
                ->when($search !== '', fn ($q) => $q->where(fn ($sq) => $sq->whereLike('location_code', "%{$search}%")->orWhereLike('name', "%{$search}%")))
                ->orderBy('location_code')
                ->limit(150);

            $models = $query->get(['id', 'location_code', 'name', 'location_type_id']);

            if ($search === '' && $selectedParentId && !$models->contains('id', $selectedParentId)) {
                $extra = StorageLocation::with('locationType:id,name')
                    ->where('warehouse_id', $warehouse->id)
                    ->where('status', 'Active')
                    ->when($expectedParentTypeId !== null, fn ($q) => $q->where('location_type_id', $expectedParentTypeId))
                    ->where('id', $selectedParentId)
                    ->first(['id', 'location_code', 'name', 'location_type_id']);
                if ($extra) {
                    $models->prepend($extra);
                }
            }

            $rows = $models->map(fn ($p) => [
                'id'               => $p->id,
                'location_code'    => $p->location_code,
                'name'             => $p->name,
                'location_type_id' => $p->location_type_id,
                'label'            => "{$p->location_code} — {$p->name}" . ($p->locationType ? " ({$p->locationType->name})" : ''),
            ])->values();
        }

        return response()->json([
            'parents'                   => $rows,
            'requires_parent'           => $expectedParentTypeId !== null,
            'is_root_only'              => $isRootOnly,
            'expected_parent_type_id'   => $expectedParentTypeId,
            'expected_parent_type_name' => $expectedParentType?->name,
            'allow_inventory_storage'   => $locType ? (bool) ($rule['allow_inventory_storage'] ?? $locType->allow_inventory_storage) : null,
            'type_allows_inventory'     => $locType ? (bool) $locType->allow_inventory_storage : null,
            'warehouse_code'            => $warehouse->code,
        ]);
    }

    public function nextCode(Request $request)
    {
        $warehouseId = (int) $request->input('warehouse_id');
        $locationTypeId = (int) $request->input('location_type_id');
        $parentId = $request->filled('parent_location_id') ? (int) $request->input('parent_location_id') : null;

        if (!$warehouseId || !$locationTypeId) {
            return response()->json(['next_code' => '', 'hierarchy_path' => '']);
        }

        $warehouse = Warehouse::find($warehouseId);
        $locType = LocationType::find($locationTypeId);
        if (!$warehouse || !$locType) {
            return response()->json(['next_code' => '', 'hierarchy_path' => '']);
        }

        $parent = $parentId
            ? StorageLocation::where('warehouse_id', $warehouse->id)->find($parentId)
            : null;

        $code = $this->generateNextCode($warehouse, $locType, $parent);
        $path = ($parent ? ($parent->hierarchy_path ?: $parent->location_code) : $warehouse->code) . ' > ' . $code;

        return response()->json([
            'next_code'      => $code,
            'hierarchy_path' => $path,
        ]);
    }

    private function resolveExpectedParentTypeRule(Warehouse $warehouse, LocationType $locType): array
    {
        $activeStructure = WarehouseLocationStructure::with('activeDetails.locationType')
            ->where('warehouse_id', $warehouse->id)
            ->where('status', WarehouseLocationStructure::STATUS_ACTIVE)
            ->orderByDesc('version_number')
            ->first();

        $detail = $activeStructure?->activeDetails?->firstWhere('location_type_id', $locType->id);
        if ($detail) {
            $expectedParentTypeId = $detail->parent_location_type_id ? (int) $detail->parent_location_type_id : null;
            $allowInv = $locType->allow_inventory_storage ? (bool) $detail->allow_inventory_storage : false;
        } else {
            $expectedParentTypeId = $locType->parent_location_type_id ? (int) $locType->parent_location_type_id : null;
            $allowInv = (bool) $locType->allow_inventory_storage;
        }

        $expectedParentType = $expectedParentTypeId ? LocationType::find($expectedParentTypeId) : null;

        return [
            'expected_parent_type_id' => $expectedParentTypeId,
            'expected_parent_type'    => $expectedParentType,
            'structure'               => $activeStructure,
            'structure_detail'        => $detail,
            'allow_inventory_storage' => $allowInv,
        ];
    }

    private function generateNextCode(Warehouse $warehouse, LocationType $locType, ?StorageLocation $parent = null): string
    {
        $rule = $this->resolveExpectedParentTypeRule($warehouse, $locType);
        $detail = $rule['structure_detail'];

        $prefixCode = $parent ? $parent->location_code : $warehouse->code;
        $sep = $detail
            ? ($detail->separator !== null ? $detail->separator : '-')
            : ($locType->default_separator ?? '-');
        $baseStart = $detail ? max(1, (int) $detail->starting_number) : 1;

        $existingSiblings = StorageLocation::where('warehouse_id', $warehouse->id)
            ->where('location_type_id', $locType->id)
            ->when($parent, fn ($q) => $q->where('parent_location_id', $parent->id), fn ($q) => $q->whereNull('parent_location_id'))
            ->count();

        $seq = $baseStart + $existingSiblings;
        do {
            $seg = $detail
                ? $detail->formatSegment($seq)
                : $locType->formatSequenceNumber($seq);
            $code = $prefixCode . $sep . $seg;
            $seq++;
        } while (StorageLocation::where('warehouse_id', $warehouse->id)->where('location_code', $code)->exists());

        return $code;
    }

    private function applyListFilters($query, Request $request): void
    {
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('storage_locations.name', "%{$search}%")
                    ->orWhereLike('storage_locations.location_code', "%{$search}%")
                    ->orWhereLike('storage_locations.hierarchy_path', "%{$search}%");
            });
        }

        $whIds = Warehouse::resolveSelectedFilterIds($request);
        if (!empty($whIds)) {
            $query->whereIn('storage_locations.warehouse_id', $whIds);
        }

        if ($locationTypeId = $request->input('location_type_id')) {
            $query->where('storage_locations.location_type_id', $locationTypeId);
        }

        if ($parentId = $request->input('parent_location_id')) {
            $query->where('storage_locations.parent_location_id', $parentId);
        } elseif ($parentCode = trim((string) $request->input('parent_code'))) {
            $query->whereHas('parent', fn ($pq) => $pq->whereLike('location_code', "%{$parentCode}%"));
        }

        if ($request->filled('is_inventory_storage')) {
            $invAllow = $request->input('is_inventory_storage');
            if ($invAllow === '1' || $invAllow === 'Yes') {
                $query->where('storage_locations.is_inventory_storage', true);
            } elseif ($invAllow === '0' || $invAllow === 'No') {
                $query->where('storage_locations.is_inventory_storage', false);
            }
        }

        if ($status = $request->input('status')) {
            $query->where('storage_locations.status', $status);
        }

        if ($ver = $request->input('configuration_version')) {
            $query->where('storage_locations.configuration_version', $ver);
        }

        if ($invStatus = $request->input('inventory_status')) {
            $stockExpr = $this->activeStockExpr();
            $occupiedIds = StockLot::query()
                ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
                ->whereNotNull('stock_lots.storage_location_id')
                ->where(function ($q) {
                    $q->whereNull('stock_lots.material_id')
                      ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
                })
                ->groupBy('stock_lots.storage_location_id')
                ->havingRaw("{$stockExpr} > 0")
                ->select('stock_lots.storage_location_id');

            if ($invStatus === 'Not Applicable') {
                $query->where('storage_locations.is_inventory_storage', false);
            } elseif ($invStatus === 'Occupied') {
                $query->where('storage_locations.is_inventory_storage', true)
                    ->whereIn('storage_locations.id', $occupiedIds);
            } elseif ($invStatus === 'Empty') {
                $query->where('storage_locations.is_inventory_storage', true)
                    ->whereNotIn('storage_locations.id', $occupiedIds);
            } elseif ($invStatus === 'Partially Occupied') {
                $sub = $this->nonDraftStockTotalsQuery();
                $query->where('storage_locations.is_inventory_storage', true)
                    ->whereNotNull('storage_locations.capacity')
                    ->where('storage_locations.capacity', '>', 0)
                    ->whereIn('storage_locations.id', function ($q) use ($sub) {
                        $q->select('sl.id')
                            ->from('storage_locations as sl')
                            ->joinSub($sub, 'st', fn ($j) => $j->on('st.storage_location_id', '=', 'sl.id'))
                            ->whereNotNull('sl.capacity')
                            ->where('sl.capacity', '>', 0)
                            ->where('st.total_qty', '>', 0)
                            ->whereColumn('st.total_qty', '<', 'sl.capacity');
                    });
            } elseif ($invStatus === 'Full') {
                $sub = $this->nonDraftStockTotalsQuery();
                $query->where('storage_locations.is_inventory_storage', true)
                    ->whereNotNull('storage_locations.capacity')
                    ->where('storage_locations.capacity', '>', 0)
                    ->whereIn('storage_locations.id', function ($q) use ($sub) {
                        $q->select('sl.id')
                            ->from('storage_locations as sl')
                            ->joinSub($sub, 'st', fn ($j) => $j->on('st.storage_location_id', '=', 'sl.id'))
                            ->whereNotNull('sl.capacity')
                            ->where('sl.capacity', '>', 0)
                            ->whereColumn('st.total_qty', '>=', 'sl.capacity');
                    });
            }
        }

        if ($from = $request->input('created_from')) {
            $query->whereDate('storage_locations.created_at', '>=', $from);
        }
        if ($to = $request->input('created_to')) {
            $query->whereDate('storage_locations.created_at', '<=', $to);
        }
    }

    private function collectDescendantIds(int $rootId): array
    {
        $all = [];
        $frontier = [$rootId];
        $depth = 0;
        while (!empty($frontier) && $depth < 12) {
            $childIds = StorageLocation::whereIn('parent_location_id', $frontier)->pluck('id')->all();
            if (empty($childIds)) {
                break;
            }
            array_push($all, ...$childIds);
            $frontier = $childIds;
            $depth++;
        }
        return $all;
    }
}
