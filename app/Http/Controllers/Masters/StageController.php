<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreStageRequest;
use App\Http\Requests\Masters\UpdateStageRequest;
use App\Models\Equipment;
use App\Models\Parameter;
use App\Models\Stage;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StageController extends Controller
{
    public function index(Request $request)
    {
        $query = Stage::with(['defaultEquipment', 'parameters']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('stage_name', "%{$search}%")
                    ->orWhereLike('stage_code', "%{$search}%")
                    ->orWhereLike('category', "%{$search}%");
            });
        }

        if ($category = $request->input('category')) {
            $query->where('category', $category);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = (int) $request->input('per_page', 10);
        $stages = $query->latest()->paginate($perPage)->withQueryString();
        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $equipments = $isFragment ? collect() : Equipment::where('status', 'Active')->get();
        $parameters = $isFragment ? collect() : Parameter::where('status', 'Active')->orderBy('name')->get();

        return view('masters.stages.index', compact('stages', 'equipments', 'parameters'));
    }

    public function store(StoreStageRequest $request)
    {
        $validated = $request->validated();
        $parameterIds = $validated['parameter_ids'] ?? [];
        unset($validated['parameter_ids']);

        if (empty($validated['stage_code'])) {
            $validated['stage_code'] = $this->generateNextStageCode();
        }

        $validated['activity_required'] = $request->boolean('activity_required', true);
        $validated['material_input_required'] = $request->boolean('material_input_required', true);
        $validated['material_output_required'] = $request->boolean('material_output_required', true);
        $validated['qc_available'] = $request->boolean('qc_available', true);
        $validated['allow_multiple_entry'] = $request->boolean('allow_multiple_entry', true);
        $validated['equipment_mandatory'] = $request->boolean('equipment_mandatory', true);

        $stage = DB::transaction(function () use ($validated, $parameterIds) {
            $stage = Stage::create($validated);
            $this->syncStageParameters($stage, $parameterIds);
            AuditService::log('masters', $stage->stage_code, 'create', null, $stage->load('parameters')->toArray(), 'Created stage');
            return $stage;
        });

        return redirect()->route('masters.stages.index')->with('success', "Stage '{$stage->stage_name}' created successfully.");
    }

    public function edit(Stage $stage)
    {
        $stage->load('parameters');
        if (request()->wantsJson()) {
            return response()->json($stage);
        }
        $equipments = Equipment::where('status', 'Active')->get();
        $parameters = Parameter::where('status', 'Active')->orderBy('name')->get();
        return view('masters.stages.edit', compact('stage', 'equipments', 'parameters'));
    }

    public function update(UpdateStageRequest $request, Stage $stage)
    {
        $validated = $request->validated();
        $parameterIds = $validated['parameter_ids'] ?? [];
        $hasParamMarker = $request->has('has_parameter_ids') || $request->has('parameter_ids');
        unset($validated['parameter_ids']);

        $validated['activity_required'] = $request->has('activity_required')
            ? $request->boolean('activity_required')
            : (bool) $stage->activity_required;
        $validated['material_input_required'] = $request->has('material_input_required')
            ? $request->boolean('material_input_required')
            : (bool) $stage->material_input_required;
        $validated['material_output_required'] = $request->has('material_output_required')
            ? $request->boolean('material_output_required')
            : (bool) $stage->material_output_required;
        $validated['qc_available'] = $request->has('qc_available')
            ? $request->boolean('qc_available')
            : (bool) $stage->qc_available;
        $validated['allow_multiple_entry'] = $request->has('allow_multiple_entry')
            ? $request->boolean('allow_multiple_entry')
            : (bool) ($stage->allow_multiple_entry ?? true);
        $validated['equipment_mandatory'] = $request->has('equipment_mandatory')
            ? $request->boolean('equipment_mandatory')
            : (bool) ($stage->equipment_mandatory ?? true);

        DB::transaction(function () use ($stage, $validated, $parameterIds, $hasParamMarker) {
            $old = $stage->load('parameters')->toArray();
            $stage->update($validated);
            if ($hasParamMarker) {
                $this->syncStageParameters($stage, $parameterIds);
            }
            AuditService::log('masters', $stage->stage_code, 'update', $old, $stage->fresh('parameters')->toArray(), 'Updated stage');
        });

        return redirect()->route('masters.stages.index')->with('success', "Stage '{$stage->stage_name}' updated successfully.");
    }

    public function destroy(Stage $stage)
    {
        if ($stage->recipeStages()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $stage->toArray();
            $stage->delete();
            AuditService::log('masters', $stage->stage_code, 'delete', $old, null, 'Deleted stage');

            return redirect()->route('masters.stages.index')->with('success', "Stage deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Stage $stage)
    {
        $old = $stage->status;
        $stage->status = ($stage->status === 'Active') ? 'Inactive' : 'Active';
        $stage->save();

        AuditService::log('masters', $stage->stage_code, 'status_change', ['status' => $old], ['status' => $stage->status], 'Toggled stage status');

        return redirect()->back()->with('success', "Stage '{$stage->stage_name}' status updated to {$stage->status}.");
    }

    public function create()
    {
        return redirect()->route('masters.stages.index');
    }

    public function show(Stage $stage)
    {
        $stage->load(['defaultEquipment', 'parameters']);
        return view('masters.stages.show', compact('stage'));
    }

    /**
     * Sync selected Stage Master parameters with sort_order.
     * Note: Never propagates changes to existing recipes or running batches.
     *
     * @param  array<int, int|string>  $parameterIds
     */
    protected function syncStageParameters(Stage $stage, array $parameterIds): void
    {
        $syncPayload = [];
        $order = 1;
        foreach ($parameterIds as $paramId) {
            $id = (int) $paramId;
            if ($id > 0 && !isset($syncPayload[$id])) {
                $syncPayload[$id] = ['sort_order' => $order++];
            }
        }
        $stage->parameters()->sync($syncPayload);
    }

    /**
     * Generate the next unique STG-XX code when stage_code is left blank.
     */
    protected function generateNextStageCode(): string
    {
        $existingCodes = Stage::withTrashed()
            ->pluck('stage_code')
            ->map(fn ($code) => strtoupper((string) $code))
            ->flip()
            ->all();

        $number = 1;
        do {
            $candidate = 'STG-' . str_pad((string) $number, 2, '0', STR_PAD_LEFT);
            $number++;
        } while (isset($existingCodes[$candidate]));

        return $candidate;
    }
}
