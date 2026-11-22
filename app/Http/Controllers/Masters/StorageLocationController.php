<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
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
    public function index(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $locationTypes = LocationType::where('status', 'Active')->orderBy('hierarchy_sequence')->orderBy('name')->get();
        $selectedWarehouseId = $request->input('warehouse_id');

        $baseQuery = StorageLocation::query()
            ->when($selectedWarehouseId, fn ($q) => $q->where('warehouse_id', $selectedWarehouseId));

        // Dynamic dashboard stats without loading all rows into memory
        $totalLocations = (clone $baseQuery)->count();
        $activeLocations = (clone $baseQuery)->where('status', 'Active')->count();
        $inactiveLocations = (clone $baseQuery)->where('status', 'Inactive')->count();
        $eligibleLocations = (clone $baseQuery)->where('status', 'Active')->where('is_inventory_storage', true)->count();

        $occupiedLocationIdsQuery = StockLot::query()
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->whereNotNull('stock_lots.storage_location_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)
                  ->orWhere('stock_lots.reserved_qty', '>', 0);
            })
            ->when($selectedWarehouseId, fn ($q) => $q->where('stock_lots.warehouse_id', $selectedWarehouseId))
            ->distinct()
            ->select('stock_lots.storage_location_id');

        $occupiedCount = (clone $baseQuery)
            ->where('status', 'Active')
            ->whereIn('id', $occupiedLocationIdsQuery)
            ->count();
        $emptyEligibleCount = max(0, $eligibleLocations - $occupiedCount);

        // Dynamic counts grouped by LocationType (zero hardcoding)
        $typeBreakdown = StorageLocation::query()
            ->when($selectedWarehouseId, fn ($q) => $q->where('storage_locations.warehouse_id', $selectedWarehouseId))
            ->whereNotNull('storage_locations.location_type_id')
            ->join('location_types', 'location_types.id', '=', 'storage_locations.location_type_id')
            ->groupBy('location_types.id', 'location_types.name', 'location_types.code')
            ->selectRaw('location_types.id, location_types.name, location_types.code, COUNT(storage_locations.id) as total')
            ->orderBy('location_types.name')
            ->get();

        // Filtered List View query
        $listQuery = StorageLocation::with(['warehouse', 'locationType', 'parent'])
            ->withCount('children');

        $this->applyListFilters($listQuery, $request);

        $sortField = in_array($request->input('sort'), ['location_code', 'name', 'status', 'created_at'], true)
            ? $request->input('sort')
            : 'id';
        $sortDir = $request->input('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = max(10, min(100, (int) $request->input('per_page', 20)));

        $locations = $listQuery->orderBy($sortField, $sortDir)->paginate($perPage)->withQueryString();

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
                ->selectRaw('stock_lots.storage_location_id, COALESCE(SUM(stock_lots.available_qty + stock_lots.reserved_qty), 0) as total_qty')
                ->pluck('total_qty', 'stock_lots.storage_location_id');

        return view('masters.locations.index', compact(
            'locations',
            'warehouses',
            'locationTypes',
            'selectedWarehouseId',
            'totalLocations',
            'activeLocations',
            'inactiveLocations',
            'occupiedCount',
            'emptyEligibleCount',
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
        $page = max(1, (int) $request->input('page', 1));
        $limit = 100;

        $query = StorageLocation::with('locationType:id,name,code')
            ->withCount('children')
            ->where('warehouse_id', $warehouseId)
            ->when($parentId, fn ($q) => $q->where('parent_location_id', $parentId), fn ($q) => $q->whereNull('parent_location_id'))
            ->orderBy('location_code');

        $total = $query->count();
        $rows = $query->skip(($page - 1) * $limit)->take($limit)->get();

        $ids = $rows->pluck('id')->all();
        $occupiedIds = empty($ids)
            ? []
            : StockLot::query()
                ->whereIn('storage_location_id', $ids)
                ->where(function ($q) {
                    $q->where('available_qty', '>', 0)->orWhere('reserved_qty', '>', 0);
                })
                ->distinct()
                ->pluck('storage_location_id')
                ->flip()
                ->all();

        $nodes = $rows->map(fn ($r) => [
            'id'                   => $r->id,
            'location_code'        => $r->location_code,
            'name'                 => $r->name,
            'type_name'            => $r->locationType?->name ?? 'General',
            'children_count'       => (int) $r->children_count,
            'is_inventory_storage' => (bool) $r->is_inventory_storage,
            'occupied'             => isset($occupiedIds[$r->id]),
            'status'               => $r->status,
            'show_url'             => route('masters.locations.show', $r),
        ]);

        return response()->json([
            'nodes'    => $nodes,
            'has_more' => ($page * $limit) < $total,
            'next_page'=> $page + 1,
            'total'    => $total,
        ]);
    }

    public function create(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $locationTypes = LocationType::where('status', 'Active')->orderBy('hierarchy_sequence')->orderBy('name')->get();
        $uoms = Uom::where('status', 'Active')->orderBy('uom_name')->get();

        $selectedWhId = $request->input('warehouse_id') ?: ($warehouses->first()?->id);
        $selectedParentId = $request->input('parent_location_id');
        $parentLoc = $selectedParentId ? StorageLocation::with('locationType')->find($selectedParentId) : null;

        if ($parentLoc) {
            $selectedWhId = $parentLoc->warehouse_id;
        }

        $parentCandidates = $selectedWhId
            ? StorageLocation::where('warehouse_id', $selectedWhId)
                ->where('status', 'Active')
                ->where(fn ($q) => $q->whereNull('location_type_id')->orWhereHas('locationType', fn ($lt) => $lt->where('can_have_children', true)))
                ->orderBy('location_code')
                ->limit(200)
                ->get(['id', 'location_code', 'name', 'location_type_id'])
            : collect();

        $location = new StorageLocation([
            'warehouse_id'         => $selectedWhId,
            'parent_location_id'   => $parentLoc?->id,
            'is_inventory_storage' => true,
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
        $warehouseId = (int) $request->input('warehouse_id');
        $validated = $request->validate([
            'warehouse_id'         => 'required|exists:warehouses,id',
            'location_type_id'     => 'nullable|exists:location_types,id',
            'parent_location_id'   => 'nullable|exists:storage_locations,id',
            'location_code'        => [
                'nullable',
                'string',
                'max:150',
                Rule::unique('storage_locations', 'location_code')->where(fn ($q) => $q->where('warehouse_id', $warehouseId)),
            ],
            'name'                 => 'required|string|max:150',
            'rack_no'              => 'nullable|string|max:30',
            'bin_no'               => 'nullable|string|max:30',
            'capacity'             => 'nullable|numeric|min:0',
            'capacity_uom_id'      => 'nullable|exists:uoms,id',
            'is_inventory_storage' => 'nullable|boolean',
            'description'          => 'nullable|string|max:1000',
            'remarks'              => 'nullable|string|max:1000',
            'status'               => 'required|in:Active,Inactive',
        ]);

        $warehouse = Warehouse::findOrFail($warehouseId);
        if ($warehouse->status !== 'Active') {
            return back()->withInput()->withErrors(['warehouse_id' => 'Only Active Warehouses can accept new storage locations.']);
        }

        $locType = !empty($validated['location_type_id']) ? LocationType::find($validated['location_type_id']) : null;
        if ($locType && $locType->status !== 'Active') {
            return back()->withInput()->withErrors(['location_type_id' => 'Selected Location Type must be Active.']);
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
        }

        if ($locType && !$locType->allow_multiple_children) {
            $dupUnderParent = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('location_type_id', $locType->id)
                ->when($parent, fn ($q) => $q->where('parent_location_id', $parent->id), fn ($q) => $q->whereNull('parent_location_id'))
                ->exists();
            if ($dupUnderParent) {
                return back()->withInput()->withErrors(['location_type_id' => "Location Type '{$locType->name}' allows only one child under this parent."]);
            }
        }

        // Auto-generate code if blank
        $code = trim((string) ($validated['location_code'] ?? ''));
        if ($code === '') {
            $prefixCode = $parent ? $parent->location_code : $warehouse->code;
            $sep = $locType?->default_separator ?? '-';
            $existingSiblings = StorageLocation::where('warehouse_id', $warehouse->id)
                ->when($parent, fn ($q) => $q->where('parent_location_id', $parent->id), fn ($q) => $q->whereNull('parent_location_id'))
                ->count();
            $seq = $existingSiblings + 1;
            do {
                $seg = $locType ? $locType->formatSequenceNumber($seq) : ('LOC' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT));
                $code = $prefixCode . $sep . $seg;
                $seq++;
            } while (StorageLocation::where('warehouse_id', $warehouse->id)->where('location_code', $code)->exists());
        }

        $hierarchyPath = ($parent ? ($parent->hierarchy_path ?: $parent->location_code) : $warehouse->code) . ' > ' . $code;
        $allowInv = $request->has('is_inventory_storage')
            ? $request->boolean('is_inventory_storage')
            : ($locType ? (bool) $locType->allow_inventory_storage : true);
        if ($locType && !$locType->allow_inventory_storage) {
            $allowInv = false;
        }

        $location = DB::transaction(function () use ($validated, $warehouse, $locType, $parent, $code, $hierarchyPath, $allowInv) {
            $loc = StorageLocation::create([
                'location_code'        => $code,
                'name'                 => $validated['name'],
                'warehouse_id'         => $warehouse->id,
                'location_type_id'     => $locType?->id,
                'parent_location_id'   => $parent?->id,
                'creation_type'        => 'Manual',
                'hierarchy_path'       => $hierarchyPath,
                'is_inventory_storage' => $allowInv,
                'rack_no'              => $validated['rack_no'] ?? null,
                'bin_no'               => $validated['bin_no'] ?? null,
                'capacity'             => $validated['capacity'] ?? null,
                'capacity_uom_id'      => $validated['capacity_uom_id'] ?? null,
                'description'          => $validated['description'] ?? null,
                'remarks'              => $validated['remarks'] ?? null,
                'status'               => $validated['status'],
                'created_by'           => auth()->id(),
                'updated_by'           => auth()->id(),
            ]);

            StorageLocationAudit::create([
                'storage_location_id' => $loc->id,
                'action_type'         => 'Create',
                'updated_value'       => json_encode(['location_code' => $loc->location_code, 'name' => $loc->name]),
                'reason'              => 'Manual creation',
                'modified_by'         => auth()->id(),
                'modified_at'         => now(),
            ]);

            AuditService::log('masters', $loc->location_code, 'create', null, $loc->toArray(), 'Created storage location');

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

        $children = $location->children()->with('locationType')->withCount('children')->paginate(25, ['*'], 'children_page')->withQueryString();
        $occupancy = $location->occupancySummary();
        $lots = $location->stockLots()
            ->with(['material.baseUom', 'product.baseUom'])
            ->leftJoin('materials', 'materials.id', '=', 'stock_lots.material_id')
            ->where(function ($q) {
                $q->whereNull('stock_lots.material_id')
                  ->orWhereRaw("COALESCE(materials.material_status, 'Finalized') != 'Draft'");
            })
            ->where(function ($q) {
                $q->where('stock_lots.available_qty', '>', 0)->orWhere('stock_lots.reserved_qty', '>', 0);
            })
            ->select('stock_lots.*')
            ->get();

        $activeStructure = $location->warehouse
            ? WarehouseLocationStructure::with('activeDetails.locationType')
                ->where('warehouse_id', $location->warehouse_id)
                ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
                ->orderByDesc('version_number')
                ->first()
            : null;

        return view('masters.locations.show', compact('location', 'children', 'occupancy', 'lots', 'activeStructure'));
    }

    public function edit(StorageLocation $location)
    {
        if (request()->wantsJson()) {
            return response()->json($location);
        }

        $location->load(['warehouse', 'locationType', 'parent']);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $uoms = Uom::where('status', 'Active')->orderBy('uom_name')->get();

        return view('masters.locations.edit', compact('location', 'warehouses', 'uoms'));
    }

    public function update(Request $request, StorageLocation $location)
    {
        if ($request->has('zone') && !$request->has('rack_no')) {
            $request->merge(['rack_no' => $request->input('zone')]);
        }

        // Prevent changing Warehouse / Location Type / Parent Location through normal edit
        if ($request->filled('warehouse_id') && (int) $request->input('warehouse_id') !== (int) $location->warehouse_id) {
            return back()->withInput()->withErrors(['warehouse_id' => 'Warehouse cannot be reassigned through Edit.']);
        }
        if ($request->filled('location_type_id') && (int) $request->input('location_type_id') !== (int) $location->location_type_id) {
            return back()->withInput()->withErrors(['location_type_id' => 'Location Type cannot be modified through Edit.']);
        }
        if ($request->has('parent_location_id') && (int) ($request->input('parent_location_id') ?: 0) !== (int) ($location->parent_location_id ?: 0)) {
            return back()->withInput()->withErrors(['parent_location_id' => 'Parent Location cannot be changed through normal Edit.']);
        }

        $validated = $request->validate([
            'location_code'   => [
                'nullable',
                'string',
                'max:150',
                Rule::unique('storage_locations', 'location_code')
                    ->where(fn ($q) => $q->where('warehouse_id', $location->warehouse_id))
                    ->ignore($location->id),
            ],
            'name'            => 'required|string|max:150',
            'rack_no'         => 'nullable|string|max:30',
            'bin_no'          => 'nullable|string|max:30',
            'capacity'        => 'nullable|numeric|min:0',
            'capacity_uom_id' => 'nullable|exists:uoms,id',
            'description'     => 'nullable|string|max:1000',
            'remarks'         => 'nullable|string|max:1000',
            'status'          => 'required|in:Active,Inactive',
            'deactivation_reason' => 'nullable|string|max:500',
        ]);

        if ($location->status === 'Active' && $validated['status'] === 'Inactive') {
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
        $newCode = isset($validated['location_code']) && trim($validated['location_code']) !== ''
            ? trim($validated['location_code'])
            : $location->location_code;

        $location->update([
            'location_code'   => $newCode,
            'name'            => $validated['name'],
            'rack_no'         => array_key_exists('rack_no', $validated) ? $validated['rack_no'] : $location->rack_no,
            'bin_no'          => array_key_exists('bin_no', $validated) ? $validated['bin_no'] : $location->bin_no,
            'capacity'        => array_key_exists('capacity', $validated) ? $validated['capacity'] : $location->capacity,
            'capacity_uom_id' => array_key_exists('capacity_uom_id', $validated) ? $validated['capacity_uom_id'] : $location->capacity_uom_id,
            'description'     => array_key_exists('description', $validated) ? $validated['description'] : $location->description,
            'remarks'         => array_key_exists('remarks', $validated) ? $validated['remarks'] : $location->remarks,
            'status'          => $validated['status'],
            'deactivation_reason' => $validated['status'] === 'Inactive' ? ($validated['deactivation_reason'] ?? $location->deactivation_reason) : null,
            'deactivated_by'      => $validated['status'] === 'Inactive' ? auth()->id() : null,
            'deactivated_at'      => $validated['status'] === 'Inactive' ? now() : null,
            'updated_by'      => auth()->id(),
        ]);

        StorageLocationAudit::create([
            'storage_location_id' => $location->id,
            'action_type'         => 'Edit',
            'previous_value'      => json_encode(['location_code' => $old['location_code'], 'name' => $old['name'], 'status' => $old['status'], 'capacity' => $old['capacity'] ?? null]),
            'updated_value'       => json_encode(['location_code' => $location->location_code, 'name' => $location->name, 'status' => $location->status, 'capacity' => $location->capacity]),
            'reason'              => $validated['deactivation_reason'] ?? 'Location updated',
            'modified_by'         => auth()->id(),
            'modified_at'         => now(),
        ]);

        AuditService::log('masters', $location->location_code, 'update', $old, $location->fresh()->toArray(), 'Updated storage location');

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
            AuditService::log('masters', $location->location_code, 'delete', $old, null, 'Deleted storage location');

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
                        ->where(fn ($q) => $q->where('available_qty', '>', 0)->orWhere('reserved_qty', '>', 0))
                        ->exists();
                    if ($invBlocked) {
                        return back()->with('error', 'Cannot cascade deactivate: one or more descendant locations hold active stock.');
                    }
                    StorageLocation::whereIn('id', $descendants)->where('status', 'Active')->update([
                        'status'              => 'Inactive',
                        'deactivation_reason' => $reason,
                        'deactivated_by'      => auth()->id(),
                        'deactivated_at'      => now(),
                        'updated_by'          => auth()->id(),
                    ]);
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
            'previous_value'      => $old,
            'updated_value'       => $target,
            'reason'              => $reason,
            'modified_by'         => auth()->id(),
            'modified_at'         => now(),
        ]);

        AuditService::log('masters', $location->location_code, 'status_change', ['status' => $old], ['status' => $target], $reason);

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
                'updated_value'       => $action === 'deactivate' ? 'Inactive' : 'Active',
                'reason'              => $reason ?: 'Bulk activation',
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
        $query = StorageLocation::with(['warehouse:id,code,name', 'locationType:id,name', 'parent:id,location_code']);
        $this->applyListFilters($query, $request);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Location ID', 'Location Code', 'Location Name', 'Warehouse', 'Type', 'Parent Code', 'Hierarchy Path', 'Inv Storage', 'Creation Type', 'Status']);
            $query->orderBy('id')->chunkById(500, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id,
                        $r->location_code,
                        $r->name,
                        $r->warehouse?->name,
                        $r->locationType?->name ?? '-',
                        $r->parent?->location_code ?? 'Warehouse Root',
                        $r->hierarchy_path,
                        $r->is_inventory_storage ? 'Yes' : 'No',
                        $r->creation_type ?? 'Manual',
                        $r->status,
                    ]);
                }
            });
            fclose($out);
        }, 'storage-locations-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function parentCandidates(Request $request, Warehouse $warehouse)
    {
        $search = trim((string) $request->input('q'));
        $rows = StorageLocation::with('locationType:id,name')
            ->where('warehouse_id', $warehouse->id)
            ->where('status', 'Active')
            ->where(fn ($q) => $q->whereNull('location_type_id')->orWhereHas('locationType', fn ($lt) => $lt->where('can_have_children', true)))
            ->when($search, fn ($q) => $q->where(fn ($sq) => $sq->where('location_code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")))
            ->orderBy('location_code')
            ->limit(150)
            ->get(['id', 'location_code', 'name', 'location_type_id'])
            ->map(fn ($p) => [
                'id'    => $p->id,
                'label' => "{$p->location_code} — {$p->name}" . ($p->locationType ? " ({$p->locationType->name})" : ''),
            ]);

        return response()->json(['parents' => $rows]);
    }

    private function applyListFilters($query, Request $request): void
    {
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('location_code', 'like', "%{$search}%")
                    ->orWhere('hierarchy_path', 'like', "%{$search}%");
            });
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($locationTypeId = $request->input('location_type_id')) {
            $query->where('location_type_id', $locationTypeId);
        }

        if ($parentId = $request->input('parent_location_id')) {
            $query->where('parent_location_id', $parentId);
        } elseif ($parentCode = trim((string) $request->input('parent_code'))) {
            $query->whereHas('parent', fn ($pq) => $pq->where('location_code', 'like', "%{$parentCode}%"));
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($ver = $request->input('configuration_version')) {
            $query->where('configuration_version', $ver);
        }

        if ($invStatus = $request->input('inventory_status')) {
            $occupiedIds = StockLot::query()
                ->whereNotNull('storage_location_id')
                ->where(fn ($q) => $q->where('available_qty', '>', 0)->orWhere('reserved_qty', '>', 0))
                ->distinct()
                ->select('storage_location_id');

            if ($invStatus === 'Not Applicable') {
                $query->where('is_inventory_storage', false);
            } elseif ($invStatus === 'Occupied') {
                $query->where('is_inventory_storage', true)->whereIn('id', $occupiedIds);
            } elseif ($invStatus === 'Empty') {
                $query->where('is_inventory_storage', true)->whereNotIn('id', $occupiedIds);
            }
        }

        if ($from = $request->input('created_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('created_to')) {
            $query->whereDate('created_at', '<=', $to);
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
