<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Models\LocationGenerationLog;
use App\Models\StorageLocation;
use App\Models\Warehouse;
use App\Models\WarehouseLocationStructure;
use App\Services\AuditService;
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

        $selectedWarehouseIds = Warehouse::resolveSelectedFilterIds($request);
        if (!empty($selectedWarehouseIds)) {
            $query->whereIn('warehouse_id', $selectedWarehouseIds);
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($genType = $request->input('generation_type')) {
            $query->where('generation_type', $genType);
        }
        if ($version = $request->input('configuration_version')) {
            $query->where('configuration_version', (int) $version);
        }
        if ($genDate = $request->input('generation_date')) {
            $query->where(function ($q) use ($genDate) {
                $q->whereDate('started_at', $genDate)
                    ->orWhere(function ($sub) use ($genDate) {
                        $sub->whereNull('started_at')->whereDate('created_at', $genDate);
                    });
            });
        }

        $sortable = [
            'generation_code',
            'configuration_version',
            'generation_type',
            'generation_scope',
            'expected_count',
            'generated_count',
            'failed_count',
            'status',
            'started_at',
            'completed_at',
            'id',
        ];
        $sort = in_array($request->input('sort'), $sortable, true) ? $request->input('sort') : 'id';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        $logs = $query->orderBy($sort, $dir)->paginate(15)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $warehouses = $isFragment
            ? collect()
            : Warehouse::where('status', 'Active')->orderBy('name')->get();
        $versions = $isFragment
            ? collect()
            : LocationGenerationLog::distinct()
                ->pluck('configuration_version')
                ->merge(WarehouseLocationStructure::distinct()->pluck('version_number'))
                ->filter()
                ->unique()
                ->sort()
                ->values();

        return view('masters.bulk-locations.index', compact('logs', 'warehouses', 'versions', 'selectedWarehouseIds'));
    }

    public function create(Request $request)
    {
        $warehouses = Warehouse::where('status', 'Active')
            ->where('detailed_location_tracking', true)
            ->orderBy('name')
            ->get();

        $selectedParentId = $request->input('target_parent_location_id');
        $parentLoc = $selectedParentId ? StorageLocation::find($selectedParentId) : null;

        $selectedWhId = ($parentLoc && $warehouses->contains('id', $parentLoc->warehouse_id))
            ? $parentLoc->warehouse_id
            : ($request->input('warehouse_id') ?: ($warehouses->first()?->id));

        $selectedGenType = in_array($request->input('generation_type'), ['Initial', 'Incremental'], true)
            ? $request->input('generation_type')
            : ($parentLoc ? 'Incremental' : 'Initial');

        $selectedGenerateDescendants = $request->has('generate_descendants')
            ? ($request->boolean('generate_descendants') ? '1' : '0')
            : '1';

        $nextGenerationCode = LocationGenerationLog::generateNextCode();

        return view('masters.bulk-locations.create', compact(
            'warehouses',
            'selectedWhId',
            'selectedGenType',
            'selectedParentId',
            'selectedGenerateDescendants',
            'nextGenerationCode'
        ));
    }

    protected function previewValidationRules(): array
    {
        return [
            'warehouse_id'              => 'required|exists:warehouses,id',
            'structure_id'              => 'nullable|exists:warehouse_location_structures,id',
            'generation_type'           => 'required|in:Initial,Incremental',
            'generation_scope'          => 'required|in:Full Configuration,Selected Parent Location,Selected Parent',
            'target_parent_location_id' => 'nullable|exists:storage_locations,id',
            'target_location_type_id'   => 'nullable|exists:location_types,id',
            'additional_count'          => 'nullable|integer|min:1',
            'generate_descendants'      => 'nullable|boolean',
            'starting_number'           => 'nullable|integer|min:1',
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
        $nextGenerationCode = $log->generation_code;

        return view('masters.bulk-locations.edit', compact('log', 'warehouses', 'selectedWhId', 'isPreviewEditable', 'nextGenerationCode'));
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

    public function destroy(LocationGenerationLog $bulkLocation)
    {
        $hasGenerated = (int) $bulkLocation->generated_count > 0
            || StorageLocation::where('generation_id', $bulkLocation->id)->exists();

        if (in_array($bulkLocation->status, ['Queued', 'Processing'], true) || $hasGenerated) {
            $msg = 'Cannot delete a generation run that is running or has generated storage locations.';
            if (request()->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $old = $bulkLocation->toArray();
        $code = $bulkLocation->generation_code;
        $bulkLocation->errors()->delete();
        $bulkLocation->delete();
        AuditService::log('masters', $code, 'delete', $old, null, 'Deleted bulk location generation log');

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Generation log deleted successfully.']);
        }

        return redirect()->route('masters.bulk-locations.index')->with('success', 'Generation log deleted successfully.');
    }

    public function progress(LocationGenerationLog $bulkLocation)
    {
        return response()->json([
            'id'                    => $bulkLocation->id,
            'generation_code'       => $bulkLocation->generation_code,
            'status'                => $bulkLocation->status,
            'expected_count'        => $bulkLocation->expected_count,
            'existing_count'        => $bulkLocation->existing_count,
            'new_count'             => $bulkLocation->new_count,
            'generated_count'       => $bulkLocation->generated_count,
            'failed_count'          => $bulkLocation->failed_count,
            'progress_percent'      => $bulkLocation->progress_percent,
            'current_location_type' => $bulkLocation->current_location_type,
            'level_progress'        => $bulkLocation->level_progress_json,
            'error_summary'         => $bulkLocation->error_summary,
            'started_at'            => $bulkLocation->started_at?->format('d-m-Y H:i:s'),
            'completed_at'          => $bulkLocation->completed_at?->format('d-m-Y H:i:s'),
        ]);
    }

    public function warehouseConfig(Request $request, Warehouse $warehouse)
    {
        $rawStructures = WarehouseLocationStructure::with(['activeDetails.locationType', 'activeDetails.parentLocationType'])
            ->where('warehouse_id', $warehouse->id)
            ->whereIn('status', [WarehouseLocationStructure::STATUS_ACTIVE, WarehouseLocationStructure::STATUS_CONFIRMED])
            ->orderByDesc('version_number')
            ->get();

        $structures = $rawStructures->map(function ($s) use ($warehouse) {
            $levelCounts = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('structure_id', $s->id)
                ->groupBy('location_type_id')
                ->selectRaw('location_type_id, COUNT(*) as cnt')
                ->pluck('cnt', 'location_type_id');

            $existingCount = (int) StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('structure_id', $s->id)
                ->count();

            return [
                'id'              => $s->id,
                'code'            => $s->configuration_code,
                'name'            => $s->configuration_name,
                'version'         => (int) $s->version_number,
                'status'          => $s->status,
                'expected_count'  => (int) $s->expected_location_count,
                'existing_count'  => $existingCount,
                'levels'          => $s->activeDetails->sortBy('hierarchy_sequence')->map(fn ($d) => [
                    'hierarchy_sequence'      => (int) $d->hierarchy_sequence,
                    'location_type_id'        => $d->location_type_id,
                    'name'                    => $d->locationType?->name,
                    'parent_location_type_id' => $d->parent_location_type_id,
                    'parent_name'             => $d->parentLocationType?->name ?? 'Warehouse (Root)',
                    'children_per_parent'     => (int) $d->number_of_children,
                    'starting_number'         => (int) ($d->starting_number ?? 1),
                    'expected_count'          => (int) $d->expected_count,
                    'existing_count'          => (int) ($levelCounts[$d->location_type_id] ?? 0),
                ])->values(),
            ];
        })->values();

        $requestedStructId = $request->input('structure_id');
        $selectedStructure = $requestedStructId
            ? $rawStructures->firstWhere('id', (int) $requestedStructId)
            : $rawStructures->first();

        $validParentTypeIds = $selectedStructure
            ? $selectedStructure->activeDetails->pluck('parent_location_type_id')->filter()->unique()->values()->all()
            : [];

        $includeAllParents = $request->boolean('include_all_parents') || (!$selectedStructure && $request->filled('selected_parent_id'));
        $parents = collect();
        $parentsTotal = 0;

        if (($selectedStructure && !empty($validParentTypeIds)) || $includeAllParents) {
            $parentQuery = StorageLocation::where('warehouse_id', $warehouse->id)
                ->where('status', 'Active')
                ->whereHas('locationType', fn ($q) => $q->where('can_have_children', true));

            if (!$includeAllParents && $selectedStructure && !empty($validParentTypeIds)) {
                $parentQuery->where('structure_id', $selectedStructure->id)
                    ->whereIn('location_type_id', $validParentTypeIds);
            }

            $search = trim((string) $request->input('parent_search'));
            if ($search !== '') {
                $parentQuery->where(function ($q) use ($search) {
                    $q->whereLike('location_code', "%{$search}%")
                        ->orWhereLike('name', "%{$search}%");
                });
            }

            $parentsTotal = (clone $parentQuery)->count();
            $limit = $search !== '' ? 250 : 200;

            $parentModels = $parentQuery->with('locationType:id,name')
                ->orderBy('location_code')
                ->limit($limit)
                ->get(['id', 'location_code', 'name', 'location_type_id']);

            if ($search === '' && ($selectedParentId = (int) $request->input('selected_parent_id'))) {
                if (!$parentModels->contains('id', $selectedParentId)) {
                    $extraParent = StorageLocation::with('locationType:id,name')
                        ->where('warehouse_id', $warehouse->id)
                        ->where('status', 'Active')
                        ->whereHas('locationType', fn ($q) => $q->where('can_have_children', true))
                        ->where('id', $selectedParentId)
                        ->first(['id', 'location_code', 'name', 'location_type_id']);
                    if ($extraParent) {
                        $parentModels->prepend($extraParent);
                    }
                }
            }

            $parents = $parentModels->map(fn ($p) => [
                'id'               => $p->id,
                'label'            => "{$p->location_code} ({$p->locationType?->name})",
                'location_type_id' => $p->location_type_id,
            ])->values();
        }

        $selectedParentIdForCounts = $request->filled('selected_parent_id') ? (int) $request->input('selected_parent_id') : null;
        $childCountsByType = StorageLocation::where('warehouse_id', $warehouse->id)
            ->when($selectedParentIdForCounts, fn ($q) => $q->where('parent_location_id', $selectedParentIdForCounts), fn ($q) => $q->whereNull('parent_location_id'))
            ->groupBy('location_type_id')
            ->selectRaw('location_type_id, COUNT(*) as cnt')
            ->pluck('cnt', 'location_type_id');

        $activeLocationTypes = \App\Models\LocationType::where('status', 'Active')
            ->orderBy('hierarchy_sequence')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'parent_location_type_id', 'hierarchy_sequence', 'allow_multiple_children']);

        return response()->json([
            'warehouse_id'          => $warehouse->id,
            'selected_structure_id' => $selectedStructure?->id,
            'structures'            => $structures,
            'parents'               => $parents,
            'parents_total'         => $parentsTotal,
            'parents_has_more'      => $parentsTotal > $parents->count(),
            'child_counts_by_type'  => $childCountsByType,
            'active_location_types' => $activeLocationTypes,
        ]);
    }
}
