<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\LocationType;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\LocationStructureService;
use Illuminate\Http\Request;

class LocationStructureController extends Controller
{
    public function __construct(protected LocationStructureService $structureService)
    {
    }

    public function index(Request $request)
    {
        $query = WarehouseLocationStructure::with(['warehouse', 'createdByUser'])
            ->withCount('details');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('configuration_code', 'like', "%{$search}%")
                    ->orWhere('configuration_name', 'like', "%{$search}%")
                    ->orWhereHas('warehouse', fn ($wq) => $wq->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
            });
        }

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $structures = $query->latest('id')->paginate(15)->withQueryString();
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();

        return view('masters.location-structures.index', compact('structures', 'warehouses'));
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

        return view('masters.location-structures.create', compact(
            'structure',
            'warehouses',
            'allWarehouses',
            'locationTypes'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id'       => 'required|exists:warehouses,id',
            'configuration_name' => 'required|string|max:150',
            'effective_from'     => 'nullable|date',
            'remarks'            => 'nullable|string|max:1000',
            'levels'             => 'required|array|min:1',
            'save_action'        => 'nullable|in:draft,confirm,activate',
        ]);

        $structure = $this->structureService->saveDraft($validated, null, auth()->user());

        $action = $request->input('save_action', 'draft');
        if ($action === 'confirm') {
            $structure = $this->structureService->confirm($structure, auth()->user());
            $msg = "Structure '{$structure->configuration_name}' confirmed (Expected Locations: " . number_format($structure->expected_location_count) . ").";
        } elseif ($action === 'activate') {
            $structure = $this->structureService->activate($structure, auth()->user());
            $msg = "Structure '{$structure->configuration_name}' activated for Bulk Location Generation.";
        } else {
            $msg = "Location Structure '{$structure->configuration_name}' saved as Draft.";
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

    public function show(WarehouseLocationStructure $locationStructure)
    {
        $locationStructure->load([
            'warehouse',
            'details.locationType',
            'details.parentLocationType',
            'createdByUser',
            'confirmedByUser',
            'activatedByUser',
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
        if (!$locationStructure->isDraft()) {
            return redirect()->route('masters.location-structures.show', $locationStructure)
                ->with('error', 'Only Draft configurations can be edited. Use "Create New Version" instead.');
        }

        $locationStructure->load(['warehouse', 'details.locationType', 'details.parentLocationType']);
        $warehouses = Warehouse::where('status', 'Active')->where('detailed_location_tracking', true)->orderBy('name')->get();
        $allWarehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();
        $locationTypes = LocationType::where('status', 'Active')->orderBy('hierarchy_sequence')->orderBy('name')->get();
        $structure = $locationStructure;

        return view('masters.location-structures.edit', compact(
            'structure',
            'warehouses',
            'allWarehouses',
            'locationTypes'
        ));
    }

    public function update(Request $request, WarehouseLocationStructure $locationStructure)
    {
        $validated = $request->validate([
            'warehouse_id'       => 'required|exists:warehouses,id',
            'configuration_name' => 'required|string|max:150',
            'effective_from'     => 'nullable|date',
            'remarks'            => 'nullable|string|max:1000',
            'levels'             => 'required|array|min:1',
            'save_action'        => 'nullable|in:draft,confirm,activate',
        ]);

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

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.location-structures.show', $structure),
            ]);
        }

        return redirect()->route('masters.location-structures.show', $structure)->with('success', $msg);
    }

    public function confirm(WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->confirm($locationStructure, auth()->user());
        return redirect()->route('masters.location-structures.show', $structure)
            ->with('success', "Configuration '{$structure->configuration_name}' confirmed.");
    }

    public function activate(WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->activate($locationStructure, auth()->user());
        return redirect()->route('masters.location-structures.show', $structure)
            ->with('success', "Configuration '{$structure->configuration_name}' activated.");
    }

    public function deactivate(WarehouseLocationStructure $locationStructure)
    {
        $structure = $this->structureService->deactivate($locationStructure, auth()->user());
        return redirect()->route('masters.location-structures.show', $structure)
            ->with('success', "Configuration '{$structure->configuration_name}' deactivated.");
    }

    public function newVersion(WarehouseLocationStructure $locationStructure)
    {
        $newDraft = $this->structureService->createNewVersion($locationStructure, auth()->user());
        return redirect()->route('masters.location-structures.edit', $newDraft)
            ->with('success', "Created Draft V{$newDraft->version_number} from V{$locationStructure->version_number}.");
    }

    public function destroy(WarehouseLocationStructure $locationStructure)
    {
        if (!$locationStructure->isDraft() || $locationStructure->generatedLocationsCount() > 0) {
            return redirect()->back()->with('error', 'Only ungenerated Draft structures can be deleted. Deactivate instead.');
        }

        $wh = $locationStructure->warehouse;
        $locationStructure->delete();
        if ($wh) {
            $this->structureService->syncWarehouseConfigStatus($wh);
        }

        return redirect()->route('masters.location-structures.index')->with('success', 'Draft structure deleted.');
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
