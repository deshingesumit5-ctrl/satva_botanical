<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\LocationGenerationLog;
use App\Models\LocationType;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\AuditService;
use App\Services\LocationStructureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LocationStructureController extends Controller
{
    public function __construct(protected LocationStructureService $structureService)
    {
    }

    public function index(Request $request)
    {
        $hasStructCol = app()->runningUnitTests()
            ? Schema::hasColumn('storage_locations', 'structure_id')
            : Cache::remember(
                'sattva_col:storage_locations.structure_id:' . md5(DB::getDriverName() . '|' . (string) DB::getDatabaseName()),
                600,
                fn () => Schema::hasColumn('storage_locations', 'structure_id')
            );

        $query = WarehouseLocationStructure::with(['warehouse', 'createdByUser']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('warehouse_location_structures.configuration_code', "%{$search}%")
                    ->orWhereLike('warehouse_location_structures.configuration_name', "%{$search}%")
                    ->orWhereHas('warehouse', fn ($wq) => $wq->whereLike('name', "%{$search}%")->orWhereLike('code', "%{$search}%"));
            });
        }

        $selectedWarehouseIds = Warehouse::resolveSelectedFilterIds($request);
        if (!empty($selectedWarehouseIds)) {
            $query->whereIn('warehouse_location_structures.warehouse_id', $selectedWarehouseIds);
        }

        if ($status = $request->input('status')) {
            $query->where('warehouse_location_structures.status', $status);
        }

        if ($request->filled('version_number')) {
            $query->where('warehouse_location_structures.version_number', (int) $request->input('version_number'));
        }

        if ($createdDate = $request->input('created_date')) {
            $query->whereDate('warehouse_location_structures.created_at', $createdDate);
        } else {
            if ($createdFrom = $request->input('created_from')) {
                $query->whereDate('warehouse_location_structures.created_at', '>=', $createdFrom);
            }
            if ($createdTo = $request->input('created_to')) {
                $query->whereDate('warehouse_location_structures.created_at', '<=', $createdTo);
            }
        }

        $rawSort = (string) $request->input('sort', 'id');
        $sortDir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        if ($rawSort === 'warehouse_code') {
            $query->leftJoin('warehouses as sort_wh', 'sort_wh.id', '=', 'warehouse_location_structures.warehouse_id')
                ->select('warehouse_location_structures.*')
                ->orderBy('sort_wh.code', $sortDir)
                ->orderBy('warehouse_location_structures.id', $sortDir);
        } elseif ($rawSort === 'warehouse_name') {
            $query->leftJoin('warehouses as sort_wh', 'sort_wh.id', '=', 'warehouse_location_structures.warehouse_id')
                ->select('warehouse_location_structures.*')
                ->orderBy('sort_wh.name', $sortDir)
                ->orderBy('warehouse_location_structures.id', $sortDir);
        } elseif ($rawSort === 'created_by') {
            $query->leftJoin('users as sort_u', 'sort_u.id', '=', 'warehouse_location_structures.created_by')
                ->select('warehouse_location_structures.*')
                ->orderBy('sort_u.name', $sortDir)
                ->orderBy('warehouse_location_structures.id', $sortDir);
        } elseif ($rawSort === 'generated_locations' && $hasStructCol) {
            $query->orderBy('storage_locations_count', $sortDir)
                ->orderBy('warehouse_location_structures.id', $sortDir);
        } else {
            $directSorts = [
                'id',
                'configuration_code',
                'configuration_name',
                'version_number',
                'total_levels',
                'expected_location_count',
                'status',
                'created_at',
            ];
            $sortField = in_array($rawSort, $directSorts, true) ? $rawSort : 'id';
            $query->orderBy("warehouse_location_structures.{$sortField}", $sortDir);
        }

        $query->withCount('details');
        if ($hasStructCol) {
            $query->withCount('storageLocations');
        }

        $structures = $query->paginate(15)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $warehouses = $isFragment ? collect() : Warehouse::where('status', 'Active')->orderBy('name')->get();
        $versions = $isFragment
            ? collect()
            : WarehouseLocationStructure::distinct()
                ->orderBy('version_number')
                ->pluck('version_number')
                ->filter()
                ->values();

        return view('masters.location-structures.index', compact(
            'structures',
            'warehouses',
            'versions',
            'selectedWarehouseIds'
        ));
    }

    public function create(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')
            ->where('detailed_location_tracking', true)
            ->orderBy('name')
            ->get();

        $allWarehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $locationTypes = LocationType::where('status', 'Active')
            ->orderBy('hierarchy_sequence')
            ->orderBy('name')
            ->get();

        $selectedWhId = $request->input('warehouse_id') ?: ($warehouses->first()?->id);
        $structure = new WarehouseLocationStructure([
            'warehouse_id'   => $selectedWhId,
            'effective_from' => now()->toDateString(),
            'status'         => WarehouseLocationStructure::STATUS_DRAFT,
            'version_number' => 1,
        ]);

        $maxVersions = WarehouseLocationStructure::whereIn('warehouse_id', $warehouses->pluck('id'))
            ->selectRaw('warehouse_id, MAX(version_number) as max_ver')
            ->groupBy('warehouse_id')
            ->pluck('max_ver', 'warehouse_id');

        $nextVersionsByWarehouse = [];
        foreach ($warehouses as $wh) {
            $nextVersionsByWarehouse[$wh->id] = (int) ($maxVersions[$wh->id] ?? 0) + 1;
        }

        $canOverrideInvStorage = auth()->user()?->hasPermission('masters.location_structures.override') ?? false;

        return view('masters.location-structures.create', compact(
            'structure',
            'warehouses',
            'allWarehouses',
            'locationTypes',
            'nextVersionsByWarehouse',
            'canOverrideInvStorage'
        ));
    }

    public function store(Request $request)
    {
        if (!$request->has('warehouse_ids') && $request->filled('warehouse_id')) {
            $request->merge(['warehouse_ids' => [$request->input('warehouse_id')]]);
        }

        $validated = $request->validate([
            'warehouse_ids'      => 'required|array|min:1',
            'warehouse_ids.*'    => 'required|exists:warehouses,id',
            'warehouse_id'       => 'nullable|exists:warehouses,id',
            'configuration_name' => 'required|string|max:150',
            'effective_from'     => 'nullable|date',
            'remarks'            => 'nullable|string|max:1000',
            'levels'             => 'required|array|min:1',
            'save_action'        => 'nullable|in:draft,confirm,activate',
        ]);

        $warehouseIds = array_values(array_unique(array_map('intval', $validated['warehouse_ids'])));
        $action = $request->input('save_action', 'draft');

        try {
            $structures = DB::transaction(function () use ($validated, $warehouseIds, $action) {
                $created = [];
                foreach ($warehouseIds as $whId) {
                    $payload = $validated;
                    $payload['warehouse_id'] = $whId;
                    $structure = $this->structureService->saveDraft($payload, null, auth()->user());

                    if ($action === 'confirm') {
                        $structure = $this->structureService->confirm($structure, auth()->user());
                    } elseif ($action === 'activate') {
                        $structure = $this->structureService->activate($structure, auth()->user());
                    }

                    $created[] = $structure;
                }
                return $created;
            });
        } catch (ValidationException $e) {
            $errors = $e->errors();
            if (isset($errors['warehouse_id']) && !isset($errors['warehouse_ids'])) {
                $errors['warehouse_ids'] = $errors['warehouse_id'];
                throw ValidationException::withMessages($errors);
            }
            throw $e;
        }

        if (count($structures) === 1) {
            $structure = $structures[0];
            if ($action === 'confirm') {
                $msg = "Structure '{$structure->configuration_name}' confirmed (Expected Locations: " . number_format($structure->expected_location_count) . ").";
            } elseif ($action === 'activate') {
                $msg = "Structure '{$structure->configuration_name}' activated for Bulk Location Generation.";
            } else {
                $msg = "Location Structure '{$structure->configuration_name}' saved as Draft.";
            }
            $redirectUrl = route('masters.location-structures.show', $structure);
        } else {
            $verb = $action === 'activate' ? 'activated' : ($action === 'confirm' ? 'confirmed' : 'saved as Draft');
            $msg = "Location Structure '{$validated['configuration_name']}' {$verb} for " . count($structures) . " warehouses.";
            $redirectUrl = route('masters.location-structures.index');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => $redirectUrl,
            ]);
        }

        return redirect($redirectUrl)->with('success', $msg);
    }

    public function show(WarehouseLocationStructure $locationStructure)
    {
        $locationStructure->load([
            'warehouse',
            'details.locationType',
            'details.parentLocationType',
            'createdByUser',
            'confirmedByUser',
            'activatedByUser',
            'updatedByUser',
        ]);
        $preview = $this->structureService->buildPreviewSummary($locationStructure);
        $versions = WarehouseLocationStructure::where('warehouse_id', $locationStructure->warehouse_id)
            ->orderByDesc('version_number')
            ->get();
        $generatedCount = $locationStructure->generatedLocationsCount();

        return view('masters.location-structures.show', compact(
            'locationStructure',
            'preview',
            'versions',
            'generatedCount'
        ));
    }

    public function edit(WarehouseLocationStructure $locationStructure)
    {
        $locationStructure->load(['warehouse', 'details.locationType', 'details.parentLocationType']);
        $warehouses = Warehouse::where('status', 'Active')->where('detailed_location_tracking', true)->orderBy('name')->get();
        $allWarehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $usedTypeIds = $locationStructure->details->pluck('location_type_id')
            ->merge($locationStructure->details->pluck('parent_location_type_id'))
            ->filter()
            ->unique()
            ->all();
        $locationTypes = LocationType::where('status', 'Active')
            ->when(!empty($usedTypeIds), fn ($q) => $q->orWhereIn('id', $usedTypeIds))
            ->orderBy('hierarchy_sequence')
            ->orderBy('name')
            ->get();
        $structure = $locationStructure;
        $levelsLocked = !$locationStructure->isDraft() && $this->hasGeneratedLocationsOrLogs($locationStructure);
        $canOverrideInvStorage = auth()->user()?->hasPermission('masters.location_structures.override') ?? false;

        return view('masters.location-structures.edit', compact(
            'structure',
            'warehouses',
            'allWarehouses',
            'locationTypes',
            'levelsLocked',
            'canOverrideInvStorage'
        ));
    }

    public function update(Request $request, WarehouseLocationStructure $locationStructure)
    {
        $levelsLocked = !$locationStructure->isDraft() && $this->hasGeneratedLocationsOrLogs($locationStructure);

        $validated = $request->validate([
            'warehouse_id'       => 'required|exists:warehouses,id',
            'configuration_name' => 'required|string|max:150',
            'effective_from'     => 'nullable|date',
            'remarks'            => 'nullable|string|max:1000',
            'levels'             => $levelsLocked ? 'nullable|array' : 'required|array|min:1',
            'save_action'        => 'nullable|in:draft,confirm,activate,update',
        ]);

        if ($locationStructure->isDraft()) {
            $structure = $this->structureService->saveDraft($validated, $locationStructure, auth()->user());

            $action = $request->input('save_action', 'draft');
            if ($action === 'confirm') {
                $structure = $this->structureService->confirm($structure, auth()->user());
                $msg = "Structure '{$structure->configuration_name}' confirmed.";
            } elseif ($action === 'activate') {
                $structure = $this->structureService->activate($structure, auth()->user());
                $msg = "Structure '{$structure->configuration_name}' activated.";
            } else {
                $msg = "Draft structure '{$structure->configuration_name}' updated.";
            }
        } else {
            $structure = $this->structureService->updateConfiguredStructure($validated, $locationStructure, $levelsLocked, auth()->user());
            $msg = "Location structure '{$structure->configuration_name}' updated successfully.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.location-structures.show', $structure),
            ]);
        }

        return redirect()->route('masters.location-structures.show', $structure)->with('success', $msg);
    }

    public function confirm(Request $request, WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->confirm($locationStructure, auth()->user());
        $msg = "Configuration '{$structure->configuration_name}' confirmed.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'status' => $structure->status]);
        }

        $redirect = $request->input('return_to') === 'index'
            ? redirect()->back()
            : redirect()->route('masters.location-structures.show', $structure);

        return $redirect->with('success', $msg);
    }

    public function activate(Request $request, WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->activate($locationStructure, auth()->user());
        $msg = "Configuration '{$structure->configuration_name}' activated.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'status' => $structure->status]);
        }

        $redirect = $request->input('return_to') === 'index'
            ? redirect()->back()
            : redirect()->route('masters.location-structures.show', $structure);

        return $redirect->with('success', $msg);
    }

    public function deactivate(Request $request, WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->deactivate($locationStructure, auth()->user());
        $msg = "Configuration '{$structure->configuration_name}' deactivated.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg, 'status' => $structure->status]);
        }

        $redirect = $request->input('return_to') === 'index'
            ? redirect()->back()
            : redirect()->route('masters.location-structures.show', $structure);

        return $redirect->with('success', $msg);
    }

    public function newVersion(WarehouseLocationStructure $locationStructure)
    {
        $newDraft = $this->structureService->createNewVersion($locationStructure, auth()->user());
        return redirect()->route('masters.location-structures.edit', $newDraft)
            ->with('success', "Created Draft V{$newDraft->version_number} from V{$locationStructure->version_number}.");
    }

    public function destroy(WarehouseLocationStructure $locationStructure)
    {
        if ($this->hasGeneratedLocationsOrLogs($locationStructure)) {
            $msg = 'This Location Structure has generated locations or generation logs and cannot be deleted. Deactivate it instead.';
            if (request()->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $old = $locationStructure->toArray();
        $code = $locationStructure->configuration_code;
        $wh = $locationStructure->warehouse;
        $locationStructure->details()->delete();
        $locationStructure->delete();
        if ($wh) {
            $this->structureService->syncWarehouseConfigStatus($wh);
        }
        AuditService::log('masters', $code, 'delete', $old, null, 'Deleted Location Structure');

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Location structure deleted successfully.']);
        }

        return redirect()->route('masters.location-structures.index')->with('success', 'Location structure deleted successfully.');
    }

    private function hasGeneratedLocationsOrLogs(WarehouseLocationStructure $structure): bool
    {
        return $structure->generatedLocationsCount() > 0
            || LocationGenerationLog::where('structure_id', $structure->id)->exists();
    }

    public function warehouseInfo(Warehouse $warehouse)
    {
        return response()->json([
            'id'                           => $warehouse->id,
            'code'                         => $warehouse->code,
            'name'                         => $warehouse->name,
            'detailed_location_tracking'   => $warehouse->supportsDetailedLocationTracking(),
            'storage_configuration_status' => $warehouse->storage_configuration_status,
            'next_version'                 => (int) WarehouseLocationStructure::where('warehouse_id', $warehouse->id)->max('version_number') + 1,
        ]);
    }
}
