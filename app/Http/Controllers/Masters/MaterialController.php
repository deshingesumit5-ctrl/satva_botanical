<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\Material;
use App\Models\MaterialCategory;
use App\Models\MaterialInitialStockDetail;
use App\Models\StockLot;
use App\Models\StorageLocation;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\ForeignKeyUsageService;
use App\Services\MaterialFinalizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MaterialController extends Controller
{
    public function __construct(
        protected ForeignKeyUsageService $fkUsage,
        protected MaterialFinalizationService $finalizationService
    ) {
    }

    public function index(Request $request)
    {
        $query = Material::with(['baseUom', 'category.parent', 'createdByUser', 'initialStock']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                  ->orWhereLike('material_code', "%{$search}%")
                  ->orWhereLike('grade', "%{$search}%")
                  ->orWhereLike('hsn_code', "%{$search}%");
            });
        }

        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        } elseif ($legacyCat = $request->input('category')) {
            $query->where('material_category', $legacyCat);
        }

        if ($uomId = $request->input('uom_id')) {
            $query->where('base_uom_id', $uomId);
        }

        if ($type = $request->input('material_type') ?? $request->input('type')) {
            $query->where('material_type', $type);
        }

        if ($matStatus = $request->input('material_status')) {
            if ($matStatus === 'Finalized') {
                $query->where(function ($q) {
                    $q->where('material_status', 'Finalized')
                      ->orWhere(fn ($sub) => $sub->whereNull('material_status')->where('status', 'Active'));
                });
            } elseif ($matStatus === 'Inactive') {
                $query->where(function ($q) {
                    $q->where('material_status', 'Inactive')
                      ->orWhere(fn ($sub) => $sub->whereNull('material_status')->where('status', 'Inactive'));
                });
            } else {
                $query->where('material_status', $matStatus);
            }
        } elseif ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        foreach ([
            'purchase_applicable',
            'production_consumption_applicable',
            'production_output_applicable',
            'inventory_applicable',
            'sales_applicable',
            'lot_tracking',
            'initial_stock_available',
        ] as $boolFilter) {
            $val = $request->input($boolFilter);
            if ($val !== null && $val !== '') {
                $query->where($boolFilter, in_array((string) $val, ['1', 'true', 'yes', 'Yes'], true));
            }
        }

        if ($createdDate = $request->input('created_date')) {
            $query->whereDate('created_at', $createdDate);
        }

        $perPage = (int) $request->input('per_page', 12);
        $materials = $query->latest()->paginate($perPage)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $categories = $isFragment ? collect() : MaterialCategory::dropdownOptions();
        $uoms = $isFragment ? collect() : Uom::dropdownOptions(true);

        return view('masters.materials.index', compact('materials', 'categories', 'uoms'));
    }

    public function create()
    {
        $uoms = Uom::dropdownOptions(true);
        $categories = MaterialCategory::dropdownOptions();
        $categoryMeta = $this->buildCategoryMetaMap($categories);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $warehouseLocationsMap = $this->buildWarehouseLocationsMap($warehouses);

        return view('masters.materials.create', compact(
            'uoms',
            'categories',
            'categoryMeta',
            'warehouses',
            'warehouseLocationsMap'
        ));
    }

    public function store(Request $request)
    {
        $this->normalizeInputs($request);
        $saveAction = $request->input('save_action', 'finalize');

        $rules = [
            'material_code'                     => 'nullable|string|max:30',
            'name'                              => 'required|string|max:150',
            'category_id'                       => 'required|exists:material_categories,id',
            'material_type'                     => 'required|in:Solid,Liquid,Powder,Gas',
            'grade'                             => 'nullable|string|max:50',
            'description'                       => 'nullable|string|max:2000',
            'specification'                     => 'nullable|string|max:2000',
            'base_uom_id'                       => 'required|exists:uoms,id',
            'alternate_uom_id'                  => 'nullable|exists:uoms,id',
            'conversion_factor'                 => 'nullable|numeric|min:0.0001',
            'purchase_applicable'               => 'nullable|boolean',
            'production_consumption_applicable' => 'nullable|boolean',
            'production_output_applicable'      => 'nullable|boolean',
            'inventory_applicable'              => 'nullable|boolean',
            'sales_applicable'                  => 'nullable|boolean',
            'reusable_recoverable'              => 'nullable|boolean',
            'qc_required'                       => 'nullable|boolean',
            'lot_tracking'                      => 'nullable|boolean',
            'is_hazardous'                      => 'nullable|boolean',
            'shelf_life_applicable'             => 'nullable|boolean',
            'shelf_life_days'                   => 'nullable|integer|min:1',
            'shelf_life'                        => 'nullable|integer|min:1',
            'storage_condition'                 => 'nullable|string|max:1000',
            'hsn_code'                          => 'nullable|string|max:20',
            'gst_applicable'                    => 'nullable|boolean',
            'gst_rate'                          => 'nullable|numeric|min:0|max:100',
            'cess_applicable'                   => 'nullable|boolean',
            'cess_rate'                         => 'nullable|numeric|min:0|max:100',
            'min_stock'                         => 'nullable|numeric|min:0',
            'reorder_level'                     => 'nullable|numeric|min:0',
            'max_stock_level'                   => 'nullable|numeric|min:0',
            'remarks'                           => 'nullable|string|max:2000',
            'initial_stock_available'           => 'nullable|boolean',
            'initial_stock_quantity'            => 'nullable|numeric|min:0.0001',
            'initial_stock_date'                => 'nullable|date',
            'initial_stock_remarks'             => 'nullable|string|max:1000',
            'initial_stock_rows'                => 'nullable|array',
            'warehouse_ids'                     => 'nullable|array',
            'warehouse_ids.*'                   => 'exists:warehouses,id',
        ];

        $validated = $request->validate($rules);
        $warehouseIds = array_values(array_unique(array_map('intval', (array) ($validated['warehouse_ids'] ?? []))));

        if ($saveAction === 'draft') {
            $material = DB::transaction(function () use ($validated, $warehouseIds) {
                $material = $this->finalizationService->saveDraft($validated, null, Auth::user());
                $material->warehouses()->sync($warehouseIds);
                return $material;
            });
            return redirect()->route('masters.materials.index')
                ->with('success', "Material '{$material->name}' ({$material->material_code}) saved as Draft.");
        }

        $finalized = DB::transaction(function () use ($validated, $warehouseIds) {
            $material = $this->finalizationService->saveDraft($validated, null, Auth::user());
            $material->warehouses()->sync($warehouseIds);
            return $this->finalizationService->finalize($material, null, Auth::user());
        });

        $msg = $finalized->initial_stock_posted
            ? "Material '{$finalized->name}' finalized and Initial Stock posted successfully."
            : "Material '{$finalized->name}' finalized successfully.";

        return redirect()->route('masters.materials.index')->with('success', $msg);
    }

    public function show(Material $material)
    {
        $material->load([
            'baseUom',
            'category.parent',
            'initialStock.details.warehouse',
            'initialStock.details.storageLocation',
            'initialStock.uom',
            'warehouses',
            'finalizedByUser',
            'createdByUser',
            'auditLogs.performedByUser',
            'stockLots.warehouse',
            'stockLots.storageLocation',
        ]);

        $lots = $material->stockLots;
        $physicalStock = (float) $lots->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty);
        $reservedStock = (float) $lots->sum('reserved_qty');
        $availableStock = (float) $lots->whereIn('qc_status', ['QC Approved', 'Released'])
            ->filter(fn($l) => !$l->expiry_date || !$l->expiry_date->isPast())
            ->sum('available_qty');
        $qcPendingStock = (float) $lots->where('qc_status', 'QC Pending')->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty);
        $qcHoldStock = (float) $lots->where('qc_status', 'QC Hold')->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty);
        $qcRejectedStock = (float) $lots->where('qc_status', 'QC Rejected')->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty);
        $expiredStock = (float) $lots->filter(fn($l) => $l->expiry_date && $l->expiry_date->isPast())
            ->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty);

        $warehouseSummary = $lots->groupBy('warehouse_id')->map(function ($grp) {
            $wh = $grp->first()->warehouse;
            return [
                'warehouse_name' => $wh?->name ?? 'Unknown',
                'warehouse_code' => $wh?->code ?? '-',
                'physical'       => (float) $grp->sum(fn($l) => (float) $l->available_qty + (float) $l->reserved_qty),
                'reserved'       => (float) $grp->sum('reserved_qty'),
                'available'      => (float) $grp->whereIn('qc_status', ['QC Approved', 'Released'])->sum('available_qty'),
            ];
        })->values();

        return view('masters.materials.show', compact(
            'material',
            'physicalStock',
            'reservedStock',
            'availableStock',
            'qcPendingStock',
            'qcHoldStock',
            'qcRejectedStock',
            'expiredStock',
            'warehouseSummary'
        ));
    }

    public function edit(Material $material)
    {
        $material->load(['initialStock.details.warehouse', 'initialStock.details.storageLocation', 'warehouses']);
        $uoms = Uom::dropdownOptions(true, $material->base_uom_id);
        $categories = MaterialCategory::dropdownOptions($material->category_id);
        $categoryMeta = $this->buildCategoryMetaMap($categories);
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $warehouseLocationsMap = $this->buildWarehouseLocationsMap($warehouses);
        $hasOperationalDeps = $material->hasOperationalDependencies() || $material->initial_stock_posted;

        return view('masters.materials.edit', compact(
            'material',
            'uoms',
            'categories',
            'categoryMeta',
            'warehouses',
            'warehouseLocationsMap',
            'hasOperationalDeps'
        ));
    }

    public function update(Request $request, Material $material)
    {
        $this->normalizeInputs($request, $material);
        $saveAction = $request->input('save_action', $material->isDraft() ? 'draft' : 'update');

        $rules = [
            'material_code'                     => 'nullable|string|max:30',
            'name'                              => 'required|string|max:150',
            'category_id'                       => 'required|exists:material_categories,id',
            'material_type'                     => 'required|in:Solid,Liquid,Powder,Gas',
            'grade'                             => 'nullable|string|max:50',
            'description'                       => 'nullable|string|max:2000',
            'specification'                     => 'nullable|string|max:2000',
            'base_uom_id'                       => 'nullable|exists:uoms,id',
            'alternate_uom_id'                  => 'nullable|exists:uoms,id',
            'conversion_factor'                 => 'nullable|numeric|min:0.0001',
            'purchase_applicable'               => 'nullable|boolean',
            'production_consumption_applicable' => 'nullable|boolean',
            'production_output_applicable'      => 'nullable|boolean',
            'inventory_applicable'              => 'nullable|boolean',
            'sales_applicable'                  => 'nullable|boolean',
            'reusable_recoverable'              => 'nullable|boolean',
            'qc_required'                       => 'nullable|boolean',
            'lot_tracking'                      => 'nullable|boolean',
            'is_hazardous'                      => 'nullable|boolean',
            'shelf_life_applicable'             => 'nullable|boolean',
            'shelf_life_days'                   => 'nullable|integer|min:1',
            'shelf_life'                        => 'nullable|integer|min:1',
            'storage_condition'                 => 'nullable|string|max:1000',
            'hsn_code'                          => 'nullable|string|max:20',
            'gst_applicable'                    => 'nullable|boolean',
            'gst_rate'                          => 'nullable|numeric|min:0|max:100',
            'cess_applicable'                   => 'nullable|boolean',
            'cess_rate'                         => 'nullable|numeric|min:0|max:100',
            'min_stock'                         => 'nullable|numeric|min:0',
            'reorder_level'                     => 'nullable|numeric|min:0',
            'max_stock_level'                   => 'nullable|numeric|min:0',
            'remarks'                           => 'nullable|string|max:2000',
            'status'                            => 'nullable|in:Active,Inactive',
            'initial_stock_available'           => 'nullable|boolean',
            'initial_stock_quantity'            => 'nullable|numeric|min:0.0001',
            'initial_stock_date'                => 'nullable|date',
            'initial_stock_remarks'             => 'nullable|string|max:1000',
            'initial_stock_rows'                => 'nullable|array',
            'warehouse_ids'                     => 'nullable|array',
            'warehouse_ids.*'                   => 'exists:warehouses,id',
        ];

        $validated = $request->validate($rules);
        $shouldSyncWarehouses = $request->has('warehouse_ids') || $request->boolean('has_warehouse_ids');
        $warehouseIds = array_values(array_unique(array_map('intval', (array) ($validated['warehouse_ids'] ?? []))));

        if ($material->isDraft()) {
            if ($saveAction === 'finalize') {
                $finalized = DB::transaction(function () use ($material, $validated, $shouldSyncWarehouses, $warehouseIds) {
                    $fin = $this->finalizationService->finalize($material, $validated, Auth::user());
                    if ($shouldSyncWarehouses) {
                        $this->syncMaterialWarehouses($fin, $warehouseIds);
                    }
                    return $fin;
                });
                $msg = $finalized->initial_stock_posted
                    ? "Material '{$finalized->name}' finalized and Initial Stock posted successfully."
                    : "Material '{$finalized->name}' finalized successfully.";
                return redirect()->route('masters.materials.index')->with('success', $msg);
            }

            $saved = DB::transaction(function () use ($material, $validated, $shouldSyncWarehouses, $warehouseIds) {
                $draft = $this->finalizationService->saveDraft($validated, $material, Auth::user());
                if ($shouldSyncWarehouses) {
                    $this->syncMaterialWarehouses($draft, $warehouseIds);
                }
                return $draft;
            });
            return redirect()->route('masters.materials.index')
                ->with('success', "Draft material '{$saved->name}' updated (no stock posted).");
        }

        // Finalized or Inactive material update (Initial Stock cannot be touched)
        $updated = DB::transaction(function () use ($material, $validated, $shouldSyncWarehouses, $warehouseIds) {
            $upd = $this->finalizationService->updateFinalized($material, $validated, Auth::user());
            if ($shouldSyncWarehouses) {
                $this->syncMaterialWarehouses($upd, $warehouseIds);
            }
            return $upd;
        });

        return redirect()->route('masters.materials.index')
            ->with('success', "Material '{$updated->name}' updated successfully.");
    }

    public function finalize(Request $request, Material $material)
    {
        $finalized = $this->finalizationService->finalize($material, null, Auth::user());
        $msg = $finalized->initial_stock_posted
            ? "Material '{$finalized->name}' finalized and Initial Stock posted to Inventory."
            : "Material '{$finalized->name}' finalized and activated for operations.";

        return redirect()->route('masters.materials.index')->with('success', $msg);
    }

    public function destroy(Material $material)
    {
        if ($material->initial_stock_posted || $this->fkUsage->isInUse('materials', $material->id, 'id', [], ['material_audit_logs', 'material_initial_stocks', 'material_warehouse'])) {
            $msg = 'This material has posted initial stock or operational references and cannot be deleted. Deactivate it instead.';
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        try {
            $old = $material->toArray();
            $this->finalizationService->recordAudit($material, 'Delete', null, json_encode($old), null, Auth::user());
            $material->initialStock()?->delete();
            $material->delete();
            AuditService::log('masters', $material->material_code, 'delete', $old, null, 'Deleted material');

            if (request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Material deleted successfully.']);
            }
            return redirect()->route('masters.materials.index')->with('success', 'Material deleted successfully.');
        } catch (\Illuminate\Database\QueryException $e) {
            if (request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'This record is already used and cannot be deleted.'], 422);
            }
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }
    }

    public function toggleStatus(Material $material)
    {
        if ($material->isDraft()) {
            return redirect()->back()->with('error', 'Draft materials cannot be toggled directly. Please finalize the material first.');
        }

        $oldStatus = $material->status;
        $newStatus = ($oldStatus === 'Active') ? 'Inactive' : 'Active';

        if ($newStatus === 'Inactive') {
            $openStock = (float) $material->stockLots()->where('status', 'Active')->sum('available_qty');
            // Allow deactivation while preserving historical records, or note stock in audit
            $reason = $openStock > 0 ? "Deactivated with {$openStock} stock balance preserved" : 'Deactivated material';
        } else {
            $reason = 'Activated material';
        }

        $material->status = $newStatus;
        $material->material_status = $newStatus === 'Active' ? Material::STATUS_FINALIZED : Material::STATUS_INACTIVE;
        $material->updated_by = Auth::id();
        $material->save();

        $this->finalizationService->recordAudit($material, $newStatus === 'Active' ? 'Activate' : 'Deactivate', 'status', $oldStatus, $newStatus, Auth::user());
        AuditService::log('masters', $material->material_code, 'status_change', ['status' => $oldStatus], ['status' => $newStatus], $reason);

        return redirect()->back()->with('success', "Material '{$material->name}' status updated to {$material->material_status}.");
    }

    public function warehouseLocations(Warehouse $warehouse)
    {
        $hasInvCol = Schema::hasColumn('storage_locations', 'is_inventory_storage');
        $locations = StorageLocation::where('warehouse_id', $warehouse->id)
            ->where('status', 'Active')
            ->when($hasInvCol, fn($q) => $q->where('is_inventory_storage', true))
            ->orderBy('location_code')
            ->get(['id', 'location_code', 'name']);

        return response()->json([
            'warehouse_id'               => $warehouse->id,
            'detailed_location_tracking' => $warehouse->supportsDetailedLocationTracking(),
            'locations'                  => $locations,
        ]);
    }

    public function initialStockReport(Request $request)
    {
        $query = MaterialInitialStockDetail::with([
            'initialStock.material.baseUom',
            'initialStock.material.finalizedByUser',
            'warehouse',
            'storageLocation',
            'lot',
        ])->whereHas('initialStock', fn($q) => $q->where('posting_status', 'Posted'));

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('lot_number', "%{$search}%")
                  ->orWhereHas('initialStock.material', fn($mq) => $mq->whereLike('name', "%{$search}%")->orWhereLike('material_code', "%{$search}%"));
            });
        }

        $selectedWarehouseIds = Warehouse::resolveSelectedFilterIds($request);
        if (!empty($selectedWarehouseIds)) {
            $query->whereIn('warehouse_id', $selectedWarehouseIds);
        }

        $rows = $query->latest('id')->paginate(25)->withQueryString();
        $warehouses = Warehouse::orderBy('name')->get();

        return view('masters.materials.initial-stock-report', compact('rows', 'warehouses', 'selectedWarehouseIds'));
    }

    protected function syncMaterialWarehouses(Material $material, array $warehouseIds): void
    {
        $oldIds = $material->warehouses()->pluck('warehouses.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        sort($warehouseIds);
        $material->warehouses()->sync($warehouseIds);

        if ($oldIds !== $warehouseIds) {
            $this->finalizationService->recordAudit(
                $material,
                'Update',
                'eligible_warehouses',
                empty($oldIds) ? 'All' : implode(',', $oldIds),
                empty($warehouseIds) ? 'All' : implode(',', $warehouseIds),
                Auth::user()
            );
        }
    }

    protected function normalizeInputs(Request $request, ?Material $existing = null): void
    {
        if ($request->has('storage_conditions') && !$request->has('storage_condition')) {
            $request->merge(['storage_condition' => $request->input('storage_conditions')]);
        }
        if ($request->has('storage_instructions') && !$request->has('storage_condition')) {
            $request->merge(['storage_condition' => $request->input('storage_instructions')]);
        }
        if ($request->has('shelf_life') && !$request->has('shelf_life_days')) {
            $request->merge(['shelf_life_days' => $request->input('shelf_life')]);
        }
        if (!$request->has('shelf_life_applicable') && $request->filled('shelf_life_days')) {
            $request->merge(['shelf_life_applicable' => true]);
        }

        $this->resolveCategoryBackwardCompat($request, $existing);

        if (!$request->filled('base_uom_id') && $existing) {
            $request->merge(['base_uom_id' => $existing->base_uom_id]);
        }
    }

    protected function resolveCategoryBackwardCompat(Request $request, ?Material $existing = null): void
    {
        if (!$request->filled('category_id')) {
            $legacyCat = $request->input('material_category');
            $legacyType = $request->input('material_type');
            if ($legacyCat || $legacyType) {
                $lookup = $legacyCat ?: $legacyType;
                $matched = MaterialCategory::whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower(trim((string) $lookup)) . '%'])
                    ->orWhereRaw('LOWER(code) = ?', [mb_strtolower(trim((string) $lookup))])
                    ->value('id');
                if (!$matched) {
                    $matched = $existing?->category_id ?: MaterialCategory::where('status', 'Active')->value('id');
                }
                if ($matched) {
                    $request->merge(['category_id' => $matched]);
                }
            } elseif ($existing?->category_id) {
                $request->merge(['category_id' => $existing->category_id]);
            }
        }

        if (!$request->filled('material_type') || !in_array($request->input('material_type'), ['Solid', 'Liquid', 'Powder', 'Gas'], true)) {
            $request->merge(['material_type' => $existing?->material_type ?: 'Solid']);
        }
    }

    protected function buildCategoryMetaMap($categories): array
    {
        $map = [];
        foreach ($categories as $cat) {
            $map[$cat->id] = [
                'default_uom_id'                    => $cat->default_uom_id,
                'purchase_applicable'               => (bool) $cat->purchase_applicable,
                'production_consumption_applicable' => (bool) $cat->production_consumption_applicable,
                'production_output_applicable'      => (bool) $cat->production_output_applicable,
                'inventory_applicable'              => (bool) $cat->inventory_applicable,
                'sales_applicable'                  => (bool) $cat->sales_applicable,
                'qc_applicable'                     => (bool) $cat->qc_applicable,
            ];
        }
        return $map;
    }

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
}
