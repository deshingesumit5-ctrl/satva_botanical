<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\LocationGenerationLog;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\BulkLocationGenerationService;
use Illuminate\Http\Request;

class BulkLocationController extends Controller
{
    public function __construct(protected BulkLocationGenerationService $bulkService)
    {
    }

    public function index(Request $request)
    {
        $query = LocationGenerationLog::with(['warehouse', 'structure', 'generatedByUser']);

        if ($warehouseId = $request->input('warehouse_id')) {
            $query->where('warehouse_id', $warehouseId);
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($genType = $request->input('generation_type')) {
            $query->where('generation_type', $genType);
        }

        $logs = $query->latest('id')->paginate(15)->withQueryString();
        $warehouses = Warehouse::where('status', 'Active')->orderBy('name')->get();

        return view('masters.bulk-locations.index', compact('logs', 'warehouses'));
    }

    public function create(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')
            ->where('detailed_location_tracking', true)
            ->orderBy('name')
            ->get();

        $selectedWhId = $request->input('warehouse_id') ?: ($warehouses->first()?->id);

        return view('masters.bulk-locations.create', compact('warehouses', 'selectedWhId'));
    }

    protected function previewValidationRules(): array
    {
        return [
            'warehouse_id'              => 'required|exists:warehouses,id',
            'structure_id'              => 'required|exists:warehouse_location_structures,id',
            'generation_type'           => 'required|in:Initial,Incremental',
            'target_parent_location_id' => 'nullable|exists:storage_locations,id',
            'target_location_type_id'   => 'nullable|exists:location_types,id',
            'additional_count'          => 'nullable|integer|min:1',
            'remarks'                   => 'nullable|string|max:1000',
            'action_mode'               => 'nullable|in:preview,start',
        ];
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->previewValidationRules());

        $log = $this->bulkService->createPreview($validated, auth()->user());

        if ($request->input('action_mode', 'preview') === 'start') {
            $log = $this->bulkService->startGeneration($log);
            $msg = "Generation '{$log->generation_code}' initiated ({$log->status}).";
            if ($request->expectsJson()) {
                return response()->json([
                    'success'  => true,
                    'message'  => $msg,
                    'redirect' => route('masters.bulk-locations.show', $log),
                ]);
            }
            return redirect()->route('masters.bulk-locations.show', $log)->with('success', $msg);
        }

        $msg = "Generation preview '{$log->generation_code}' ready (" . number_format($log->expected_count) . " expected locations).";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.bulk-locations.show', $log),
            ]);
        }

        return redirect()->route('masters.bulk-locations.show', $log)->with('success', $msg);
    }

    public function show(LocationGenerationLog $bulkLocation)
    {
        $bulkLocation->load(['warehouse', 'structure.activeDetails.locationType', 'targetParentLocation', 'generatedByUser', 'errors.locationType']);
        $log = $bulkLocation;

        return view('masters.bulk-locations.show', compact('log'));
    }

    public function edit(LocationGenerationLog $bulkLocation)
    {
        $log = $bulkLocation->load(['warehouse', 'structure.activeDetails.locationType', 'targetParentLocation', 'targetLocationType']);
        $warehouses = Warehouse::where('status', 'Active')
            ->where('detailed_location_tracking', true)
            ->orderBy('name')
            ->get();

        $isPreviewEditable = in_array($log->status, ['Draft', 'Preview'], true);
        $selectedWhId = old('warehouse_id', $log->warehouse_id);

        return view('masters.bulk-locations.edit', compact('log', 'warehouses', 'selectedWhId', 'isPreviewEditable'));
    }

    public function update(Request $request, LocationGenerationLog $bulkLocation)
    {
        $isPreviewEditable = in_array($bulkLocation->status, ['Draft', 'Preview'], true);

        if ($isPreviewEditable) {
            $validated = $request->validate($this->previewValidationRules());
            $log = $this->bulkService->updatePreview($bulkLocation, $validated, auth()->user());

            if ($request->input('action_mode') === 'start') {
                $log = $this->bulkService->startGeneration($log);
                $msg = "Generation '{$log->generation_code}' updated and initiated ({$log->status}).";
            } else {
                $msg = "Generation preview '{$log->generation_code}' updated (" . number_format($log->expected_count) . " expected locations).";
            }
        } else {
            $validated = $request->validate([
                'remarks' => 'nullable|string|max:1000',
            ]);
            $log = $this->bulkService->updatePreview($bulkLocation, $validated, auth()->user());
            $msg = "Generation '{$log->generation_code}' updated successfully.";
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.bulk-locations.index'),
            ]);
        }

        return redirect()->route('masters.bulk-locations.index')->with('success', $msg);
    }

    public function start(LocationGenerationLog $bulkLocation)
    {
        $log = $this->bulkService->startGeneration($bulkLocation);

        return redirect()->route('masters.bulk-locations.show', $log)
            ->with('success', "Generation '{$log->generation_code}' finished with status: {$log->status}.");
    }

    public function retry(LocationGenerationLog $bulkLocation)
    {
        $result = $this->bulkService->retryFailed($bulkLocation, auth()->user());

        return redirect()->route('masters.bulk-locations.show', $bulkLocation)
            ->with('success', "Retry processed: {$result['resolved']} resolved, {$result['still_failed']} remaining failed.");
    }

    public function progress(LocationGenerationLog $bulkLocation)
    {
        return response()->json([
            'id'                    => $bulkLocation->id,
            'generation_code'       => $bulkLocation->generation_code,
            'status'                => $bulkLocation->status,
            'expected_count'        => $bulkLocation->expected_count,
            'generated_count'       => $bulkLocation->generated_count,
            'failed_count'          => $bulkLocation->failed_count,
            'progress_percent'      => $bulkLocation->progress_percent,
            'current_location_type' => $bulkLocation->current_location_type,
            'level_progress'        => $bulkLocation->level_progress_json,
            'completed_at'          => $bulkLocation->completed_at?->format('d-m-Y H:i:s'),
        ]);
    }

    public function warehouseConfig(Request $request, Warehouse $warehouse)
    {
        $structures = WarehouseLocationStructure::with(['activeDetails.locationType', 'activeDetails.parentLocationType'])
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
            ->orderByDesc('version_number')
            ->get()
            ->map(function ($s) use ($warehouse) {
                $existingCount = StorageLocation::where('warehouse_id', $warehouse->id)
                    ->where('structure_id', $s->id)
                    ->count();
                return [
                    'id'              => $s->id,
                    'code'            => $s->configuration_code,
                    'name'            => $s->configuration_name,
                    'version'         => $s->version_number,
                    'status'          => $s->status,
                    'expected_count'  => $s->expected_location_count,
                    'existing_count'  => $existingCount,
                    'levels'          => $s->activeDetails->map(fn ($d) => [
                        'location_type_id'        => $d->location_type_id,
                        'name'                    => $d->locationType?->name,
                        'parent_location_type_id' => $d->parent_location_type_id,
                        'parent_name'             => $d->parentLocationType?->name ?? 'Warehouse (Root)',
                        'children_per_parent'     => $d->number_of_children,
                        'expected_count'          => $d->expected_count,
                    ])->values(),
                ];
            });

        $parentQuery = StorageLocation::where('warehouse_id', $warehouse->id)
            ->where('status', 'Active')
            ->whereHas('locationType', fn ($q) => $q->where('can_have_children', true));

        if ($search = trim((string) $request->input('parent_search'))) {
            $parentQuery->where(function ($q) use ($search) {
                $q->whereLike('location_code', "%{$search}%")
                    ->orWhereLike('name', "%{$search}%");
            });
        }

        $parents = $parentQuery->with('locationType:id,name')
            ->orderBy('location_code')
            ->limit(100)
            ->get(['id', 'location_code', 'name', 'location_type_id'])
            ->map(fn ($p) => [
                'id'               => $p->id,
                'label'            => "{$p->location_code} ({$p->locationType?->name})",
                'location_type_id' => $p->location_type_id,
            ]);

        return response()->json([
            'warehouse_id' => $warehouse->id,
            'structures'   => $structures,
            'parents'      => $parents,
        ]);
    }
}
