<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\BatchActivityExecution;
use App\Models\BatchMaterialConsumption;
use App\Models\BatchMaterialRequirement;
use App\Models\BatchParameterReading;
use App\Models\BatchStageExecution;
use App\Models\BatchStageOutput;
use App\Models\Equipment;
use App\Models\Material;
use App\Models\Parameter;
use App\Models\Product;
use App\Models\RecipeMaterial;
use App\Models\RecipeParameter;
use App\Models\StockLot;
use App\Models\Uom;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\ProductionService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductionExecutionController extends Controller
{
    protected ProductionService $productionService;
    protected StockService $stockService;

    public function __construct(ProductionService $productionService, StockService $stockService)
    {
        $this->productionService = $productionService;
        $this->stockService = $stockService;
    }

    public function show(Batch $batch, Request $request, $stage_execution_id = null)
    {
        // Auto-initialize stage executions if batch has none yet
        if ($batch->stageExecutions()->count() === 0 && $batch->recipeVersion) {
            $stages = $batch->recipeVersion->stages()->orderBy('sequence_no')->get();
            $first = true;
            foreach ($stages as $stage) {
                BatchStageExecution::create([
                    'batch_id' => $batch->id,
                    'recipe_stage_id' => $stage->id,
                    'execution_number' => 1,
                    'stage_name' => $stage->stage->stage_name ?? $stage->stage->name ?? ('Stage ' . $stage->sequence_no),
                    'sequence_no' => $stage->sequence_no,
                    'occurrence_no' => $stage->occurrence_no,
                    'execution_type' => 'Original',
                    'status' => $first ? 'In Progress' : 'Pending',
                    'qc_status' => $stage->qc_required ? 'Pending' : 'Not Required',
                    'equipment_id' => $stage->stage?->default_equipment_id,
                    'actual_operator_name' => $batch->supervisor_name,
                    'operator_count' => $batch->operator_count,
                    'start_time' => $first ? now() : null,
                ]);
                $first = false;
            }
        }

        $batch->load([
            'product',
            'recipe',
            'recipeVersion',
            'uom',
            'stageExecutions.stage',
            'stageExecutions.recipeStage',
            'stageExecutions.equipment',
            'stageExecutions.activities.recipeStageActivity.activity',
            'stageExecutions.parameters.recipeParameter.parameter',
            'stageExecutions.outputs.material',
            'stageExecutions.outputs.product',
            'stageExecutions.outputs.uom',
            'stageExecutions.authorizedByUser',
            'stageExecutions.qcRequest',
            'materialAllocations.stockLot.material',
            'materialConsumptions.stockLot.warehouse',
        ]);

        $stageExecutions = $batch->stageExecutions()
            ->with(['stage', 'recipeStage', 'authorizedByUser', 'qcRequest'])
            ->orderBy('sequence_no')
            ->orderBy('execution_number')
            ->get();

        // Compute lock state for every stage execution
        $stageLockStates = [];
        foreach ($stageExecutions as $se) {
            $stageLockStates[$se->id] = $this->productionService->getStageLockState($batch, $se);
        }

        $requestedStageId = $stage_execution_id ?? $request->input('stage_execution_id');
        $activeExecution = null;

        if ($requestedStageId) {
            $targetExec = $stageExecutions->firstWhere('id', (int) $requestedStageId);
            if ($targetExec) {
                $lockInfo = $stageLockStates[$targetExec->id] ?? ['locked' => false];
                if (!empty($lockInfo['locked'])) {
                    $msg = "Stage Locked: {$lockInfo['tooltip']}. Stage Seq {$targetExec->sequence_no} ({$targetExec->stage_name}) cannot be opened until preceding stage completion requirements are met.";
                    if ($request->expectsJson()) {
                        return response()->json(['message' => $msg], 403);
                    }
                    return response()->view('errors.403', [
                        'message' => $msg,
                        'permissionCode' => $lockInfo['tooltip'],
                    ], 403);
                }
                $activeExecution = $targetExec;
            }
        }

        if (!$activeExecution) {
            $unlockedExecs = $stageExecutions->filter(fn ($se) => empty($stageLockStates[$se->id]['locked']));
            $activeExecution = $unlockedExecs->firstWhere('status', 'In Progress')
                ?? $unlockedExecs->firstWhere('status', 'Rework Required')
                ?? $unlockedExecs->firstWhere('status', 'QC Pending')
                ?? $unlockedExecs->firstWhere('status', 'Ready')
                ?? $unlockedExecs->firstWhere('status', 'Pending')
                ?? $unlockedExecs->last()
                ?? $stageExecutions->first();
        }

        // Sync missing stage activities and parameter readings from RecipeStage only for editable stages
        if ($activeExecution && $activeExecution->recipeStage && !in_array($activeExecution->status, ['Completed', 'Approved', 'Skipped', 'QC Pending'], true)) {
            $recipeStage = $activeExecution->recipeStage()->with([
                'activities.activity',
                'parameters.parameter',
                'inputMaterials.material.baseUom',
                'inputMaterials.uom',
                'outputMaterials.material.baseUom',
                'outputMaterials.product.baseUom',
                'outputMaterials.uom',
                'qcTests',
            ])->first();

            if ($recipeStage) {
                foreach ($recipeStage->activities as $act) {
                    if ($act->activity) {
                        BatchActivityExecution::firstOrCreate(
                            [
                                'batch_stage_execution_id' => $activeExecution->id,
                                'recipe_stage_activity_id' => $act->id,
                            ],
                            [
                                'activity_name' => $act->activity->name,
                                'sequence_no' => $act->sequence_no,
                                'status' => 'Pending',
                            ]
                        );
                    }
                }

                foreach ($recipeStage->parameters as $param) {
                    if ($param->parameter) {
                        BatchParameterReading::firstOrCreate(
                            [
                                'batch_stage_execution_id' => $activeExecution->id,
                                'recipe_parameter_id' => $param->id,
                            ],
                            [
                                'parameter_name' => $param->parameter->name,
                                'parameter_type' => $param->parameter->parameter_type ?? 'Numeric',
                                'uom' => $param->parameter->uom,
                                'target_value' => $param->target_value,
                                'min_value' => $param->min_value,
                                'max_value' => $param->max_value,
                                'is_within_range' => true,
                            ]
                        );
                    }
                }

                // Ensure parameters referenced in expected_process_conditions or acceptance_parameter_ids
                // also appear in Section C so operators can enter readings for them.
                $existingParamIds = $recipeStage->parameters->pluck('parameter_id')->map(fn ($id) => (int) $id)->all();
                $conditionSpecs = [];
                if (is_array($recipeStage->expected_process_conditions)) {
                    foreach ($recipeStage->expected_process_conditions as $cond) {
                        if (!is_array($cond) || empty($cond['parameter_id'])) {
                            continue;
                        }
                        $pId = (int) $cond['parameter_id'];
                        $op = $cond['operator'] ?? '=';
                        $val = $cond['value'] ?? null;
                        $maxVal = $cond['max_value'] ?? null;
                        $conditionSpecs[$pId] = [
                            'target' => $op === '=' ? $val : null,
                            'min' => in_array($op, ['>', '>=', 'between', '='], true) ? $val : null,
                            'max' => $op === 'between' ? $maxVal : (in_array($op, ['<', '<=', '='], true) ? $val : null),
                        ];
                    }
                }
                if (is_array($recipeStage->acceptance_parameter_ids)) {
                    foreach ($recipeStage->acceptance_parameter_ids as $accParamId) {
                        $pId = (int) $accParamId;
                        if ($pId > 0 && !isset($conditionSpecs[$pId])) {
                            $conditionSpecs[$pId] = ['target' => null, 'min' => null, 'max' => null];
                        }
                    }
                }

                foreach ($conditionSpecs as $condParamId => $bounds) {
                    if (in_array($condParamId, $existingParamIds, true)) {
                        continue;
                    }
                    $paramModel = Parameter::find($condParamId);
                    if (!$paramModel) {
                        continue;
                    }
                    $rp = RecipeParameter::firstOrCreate(
                        [
                            'recipe_stage_id' => $recipeStage->id,
                            'parameter_id' => $paramModel->id,
                        ],
                        [
                            'target_value' => $bounds['target'],
                            'min_value' => $bounds['min'],
                            'max_value' => $bounds['max'],
                            'is_mandatory' => true,
                            'deviation_action' => 'Block',
                            'display_sequence' => ($recipeStage->parameters->max('display_sequence') ?? 0) + 1,
                        ]
                    );
                    $existingParamIds[] = $condParamId;

                    BatchParameterReading::firstOrCreate(
                        [
                            'batch_stage_execution_id' => $activeExecution->id,
                            'recipe_parameter_id' => $rp->id,
                        ],
                        [
                            'parameter_name' => $paramModel->name,
                            'parameter_type' => $paramModel->parameter_type ?? 'Numeric',
                            'uom' => $paramModel->uom,
                            'target_value' => $rp->target_value,
                            'min_value' => $rp->min_value,
                            'max_value' => $rp->max_value,
                            'is_within_range' => true,
                        ]
                    );
                }
            }
        }

        if ($activeExecution) {
            $activeExecution->load([
                'activities.recipeStageActivity.activity',
                'parameters.recipeParameter.parameter',
                'outputs.material',
                'outputs.product',
                'outputs.uom',
                'recipeStage.inputMaterials.material.baseUom',
                'recipeStage.inputMaterials.uom',
                'recipeStage.outputMaterials.material.baseUom',
                'recipeStage.outputMaterials.product.baseUom',
                'recipeStage.outputMaterials.uom',
                'authorizedByUser',
                'qcRequest.submittedByUser',
            ]);
        }

        $completionEvaluation = $activeExecution
            ? $this->productionService->evaluateStageCompletion($activeExecution)
            : null;

        // Recompute lock states after syncing activeExecution relations
        foreach ($stageExecutions as $se) {
            $stageLockStates[$se->id] = $this->productionService->getStageLockState($batch, $se);
        }

        // Build structured input materials + real-time lot options
        $inputMaterialCards = [];
        $availableLotsByMaterial = [];
        $outputMaterialRows = [];

        if ($activeExecution) {
            $inputData = $this->buildInputMaterialData($batch, $activeExecution);
            $inputMaterialCards = $inputData['cards'];
            $availableLotsByMaterial = $inputData['lotsByMaterial'];
            $outputMaterialRows = $this->buildOutputMaterialRows($batch, $activeExecution);
        }

        // Batch stage progress summary
        $stagesBySeq = $stageExecutions->groupBy('sequence_no');
        $totalStagesCount = $stagesBySeq->count();
        $completedStagesCount = $stagesBySeq->filter(function ($group) {
            $latest = $group->last();
            return $latest && in_array($latest->status, ['Completed', 'Approved', 'Skipped'], true);
        })->count();
        $progressPercent = $totalStagesCount > 0 ? (int) round(($completedStagesCount / $totalStagesCount) * 100) : 0;

        $equipments = Equipment::where('status', 'Active')->get();
        $warehouses = Warehouse::where('status', 'Active')->get();
        $uoms = Uom::where('status', 'Active')->get();
        $materials = Material::where('status', 'Active')->orderBy('name')->get();
        $products = Product::where('status', 'Active')->orderBy('name')->get();

        return response()
            ->view('production.execution.show', compact(
                'batch',
                'stageExecutions',
                'activeExecution',
                'stageLockStates',
                'completionEvaluation',
                'inputMaterialCards',
                'availableLotsByMaterial',
                'outputMaterialRows',
                'totalStagesCount',
                'completedStagesCount',
                'progressPercent',
                'equipments',
                'warehouses',
                'uoms',
                'materials',
                'products'
            ))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * AJAX endpoint returning live available lots and quantities for a material or stage.
     */
    public function materialLots(Batch $batch, Request $request)
    {
        $materialId = $request->input('material_id');
        $stageExecutionId = $request->input('stage_execution_id');

        $materialIds = [];
        if ($materialId) {
            $materialIds = [(int) $materialId];
        } elseif ($stageExecutionId) {
            $exec = BatchStageExecution::where('batch_id', $batch->id)->find($stageExecutionId);
            if ($exec && $exec->recipeStage) {
                $materialIds = $exec->recipeStage->inputMaterials()->pluck('material_id')->filter()->unique()->values()->all();
            }
        }

        $lotsMap = $this->fetchAvailableLotsForMaterials($materialIds);

        if ($materialId) {
            return response()->json([
                'success' => true,
                'material_id' => (int) $materialId,
                'lots' => $lotsMap[(int) $materialId] ?? [],
            ]);
        }

        return response()->json([
            'success' => true,
            'lots_by_material' => $lotsMap,
        ]);
    }

    protected function fetchAvailableLotsForMaterials(array $materialIds, array $includeLotIds = []): array
    {
        if (empty($materialIds) && empty($includeLotIds)) {
            return [];
        }

        $lots = StockLot::with(['warehouse', 'storageLocation', 'material.baseUom'])
            ->where(function ($q) use ($materialIds, $includeLotIds) {
                $q->where(function ($availQ) use ($materialIds) {
                    if (!empty($materialIds)) {
                        $availQ->whereIn('material_id', $materialIds);
                    } else {
                        $availQ->whereRaw('1 = 0');
                    }
                    $availQ->where('status', 'Active')
                        ->where('available_qty', '>', 0)
                        ->where(function ($expQ) {
                            $expQ->whereNull('expiry_date')
                                ->orWhereDate('expiry_date', '>=', Carbon::today()->toDateString());
                        })
                        ->whereNotIn('qc_status', ['QC Rejected', 'QC Hold']);
                });

                if (!empty($includeLotIds)) {
                    $q->orWhereIn('id', $includeLotIds);
                }
            })
            ->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END, expiry_date ASC')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($lots as $lot) {
            $uom = $lot->material?->baseUom;
            $uomLabel = $uom?->symbol ?: ($uom?->uom_code ? strtolower($uom->uom_code) : '');
            $avail = (float) $lot->available_qty;

            $grouped[(int) $lot->material_id][] = [
                'id' => $lot->id,
                'lot_number' => $lot->lot_number,
                'material_id' => (int) $lot->material_id,
                'warehouse_name' => $lot->warehouse?->name ?? '-',
                'available_qty' => $avail,
                'available_qty_formatted' => $this->stockService->formatQty($avail),
                'uom' => $uomLabel,
                'expiry_date' => $lot->expiry_date ? $lot->expiry_date->format('d-m-Y') : null,
                'qc_status' => $lot->qc_status,
                'status' => $lot->status,
            ];
        }

        return $grouped;
    }

    protected function buildInputMaterialData(Batch $batch, BatchStageExecution $activeExecution): array
    {
        $recipeStage = $activeExecution->recipeStage;
        $recipeInputs = $recipeStage ? $recipeStage->inputMaterials : collect();

        $existingConsumptions = BatchMaterialConsumption::with(['material.baseUom', 'stockLot.warehouse', 'uom'])
            ->where('batch_id', $batch->id)
            ->where('recipe_stage_id', $activeExecution->recipe_stage_id)
            ->where(function ($q) use ($activeExecution) {
                $q->where('batch_stage_execution_id', $activeExecution->id)
                    ->orWhereNull('batch_stage_execution_id');
            })
            ->orderBy('id')
            ->get();

        $materialIds = $recipeInputs->pluck('material_id')
            ->merge($existingConsumptions->pluck('material_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $referencedLotIds = $existingConsumptions->pluck('stock_lot_id')->filter()->unique()->values()->all();
        $lotsByMaterial = $this->fetchAvailableLotsForMaterials($materialIds, $referencedLotIds);

        $version = $batch->recipeVersion;
        $refBatchSize = (float) ($version?->reference_batch_size ?: $batch->planned_qty);
        $ratio = ($refBatchSize > 0) ? ((float) $batch->planned_qty / $refBatchSize) : 1.0;

        $cards = [];
        $coveredMaterialIds = [];

        $eligibility = app(\App\Services\EligibilityService::class);

        foreach ($recipeInputs as $rm) {
            if (!$rm->material_id) {
                continue;
            }
            $rm->material?->loadMissing('category');
            $isInv = $rm->material ? $eligibility->isInventoryItem($rm->material) : true;
            $coveredMaterialIds[] = (int) $rm->material_id;

            if ($rm->quantity_basis === 'Percentage') {
                $plannedQty = ((float) $batch->planned_qty * (float) $rm->percentage_basis) / 100.0;
            } elseif ($rm->quantity_basis === 'Fixed') {
                $plannedQty = (float) $rm->standard_qty;
            } else {
                $plannedQty = (float) $rm->standard_qty * $ratio;
            }
            $plannedQty = round($plannedQty, 4);

            $uom = $rm->uom ?? $rm->material?->baseUom;
            $uomLabel = $uom?->symbol ?: ($uom?->uom_code ? strtolower($uom->uom_code) : 'kg');

            $rows = $existingConsumptions->where('material_id', $rm->material_id)->values();

            $preAllocatedQty = (float) $batch->materialAllocations
                ->where('recipe_stage_id', $activeExecution->recipe_stage_id)
                ->where('material_id', $rm->material_id)
                ->sum('allocated_qty');

            $cards[] = [
                'recipe_material_id' => $rm->id,
                'material_id' => (int) $rm->material_id,
                'material_name' => $rm->material?->name ?? ('Material #' . $rm->material_id),
                'material_code' => $rm->material?->material_code ?? '',
                'uom_id' => $rm->uom_id ?? $rm->material?->base_uom_id ?? $batch->uom_id,
                'uom_label' => $uomLabel,
                'planned_qty' => $plannedQty,
                'planned_qty_formatted' => $this->stockService->formatQty($plannedQty),
                'pre_allocated_qty' => $preAllocatedQty,
                'is_mandatory' => (bool) $rm->is_mandatory,
                'is_inventory_item' => $isInv,
                'multiple_lot_support' => (bool) ($rm->multiple_lot_support ?? true),
                'rows' => $rows,
            ];
        }

        // Also include any ad-hoc consumptions not tied to a recipe input row
        foreach ($existingConsumptions->groupBy('material_id') as $matId => $matRows) {
            if (in_array((int) $matId, $coveredMaterialIds, true)) {
                continue;
            }
            $firstRow = $matRows->first();
            $uom = $firstRow->uom ?? $firstRow->material?->baseUom;
            $uomLabel = $uom?->symbol ?: ($uom?->uom_code ? strtolower($uom->uom_code) : 'kg');

            $cards[] = [
                'recipe_material_id' => null,
                'material_id' => (int) $matId,
                'material_name' => $firstRow->material?->name ?? ('Material #' . $matId),
                'material_code' => $firstRow->material?->material_code ?? '',
                'uom_id' => $firstRow->uom_id ?? $batch->uom_id,
                'uom_label' => $uomLabel,
                'planned_qty' => (float) $matRows->sum('allocated_qty'),
                'planned_qty_formatted' => $this->stockService->formatQty((float) $matRows->sum('allocated_qty')),
                'pre_allocated_qty' => 0,
                'is_mandatory' => false,
                'multiple_lot_support' => true,
                'rows' => $matRows->values(),
            ];
        }

        return [
            'cards' => $cards,
            'lotsByMaterial' => $lotsByMaterial,
        ];
    }

    protected function buildOutputMaterialRows(Batch $batch, BatchStageExecution $activeExecution): array
    {
        $recipeStage = $activeExecution->recipeStage;
        $recipeOutputs = $recipeStage ? $recipeStage->outputMaterials : collect();
        $savedOutputs = $activeExecution->outputs;

        $version = $batch->recipeVersion;
        $refBatchSize = (float) ($version?->reference_batch_size ?: $batch->planned_qty);
        $ratio = ($refBatchSize > 0) ? ((float) $batch->planned_qty / $refBatchSize) : 1.0;

        $rows = [];
        $usedOutputIds = [];

        foreach ($recipeOutputs as $idx => $ro) {
            if ($ro->quantity_basis === 'Percentage') {
                $plannedQty = ((float) $batch->planned_qty * (float) $ro->percentage_basis) / 100.0;
            } elseif ($ro->quantity_basis === 'Fixed') {
                $plannedQty = (float) $ro->standard_qty;
            } else {
                $plannedQty = (float) $ro->standard_qty * $ratio;
            }
            $plannedQty = round($plannedQty, 4);

            $name = $ro->material?->name
                ?? $ro->product?->name
                ?? trim(($ro->output_type ?? 'Output') . ($ro->material_category ? " ({$ro->material_category})" : ''));

            $matched = $savedOutputs->first(function ($so) use ($ro, $name, $usedOutputIds) {
                if (in_array($so->id, $usedOutputIds, true)) {
                    return false;
                }
                if ($ro->material_id && (int) $so->material_id === (int) $ro->material_id && $so->output_type === ($ro->output_type ?? 'WIP')) {
                    return true;
                }
                if ($ro->product_id && (int) $so->product_id === (int) $ro->product_id && $so->output_type === ($ro->output_type ?? 'Finished')) {
                    return true;
                }
                return strtolower((string) $so->output_name) === strtolower($name) && $so->output_type === ($ro->output_type ?? 'WIP');
            });

            if ($matched) {
                $usedOutputIds[] = $matched->id;
            }

            $uom = $ro->uom ?? $ro->material?->baseUom ?? $ro->product?->baseUom ?? $batch->uom;
            $uomLabel = $uom?->symbol ?: ($uom?->uom_code ?: 'KG');

            $rows[] = [
                'key' => 'rm_' . $ro->id . '_' . $idx,
                'id' => $matched?->id,
                'output_type' => $ro->output_type ?? 'WIP',
                'material_id' => $ro->material_id,
                'product_id' => $ro->product_id,
                'output_name' => $name,
                'planned_qty' => $plannedQty,
                'actual_qty' => $matched ? (float) $matched->actual_qty : null,
                'uom_id' => $ro->uom_id ?? $batch->uom_id,
                'uom_label' => $uomLabel,
                'is_mandatory' => (bool) $ro->is_mandatory,
                'qc_required' => (bool) $ro->qc_required,
                'destination_warehouse_id' => $ro->destination_warehouse_id,
            ];
        }

        return $rows;
    }

    public function startStage(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        $stageExecution->update([
            'status' => 'In Progress',
            'start_time' => $stageExecution->start_time ?? now(),
        ]);

        return back()->with('success', "Stage '{$stageExecution->stage_name}' started.");
    }

    /**
     * Validate submitted material lot allocations against real database stock.
     * Returns normalized rows ready for persistence.
     */
    protected function validateSubmittedMaterialAllocations(Request $request, Batch $batch, BatchStageExecution $stageExecution, bool $isSubmitting): array
    {
        $rawAllocations = $request->input('material_allocations');
        if ($rawAllocations === null) {
            return [];
        }

        $normalized = [];
        $requestedQtyByLot = [];

        foreach ($rawAllocations as $materialKey => $rows) {
            if (!is_array($rows)) {
                continue;
            }

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $consId = !empty($row['id']) ? (int) $row['id'] : null;
                $materialId = !empty($row['material_id']) ? (int) $row['material_id'] : (int) $materialKey;
                $lotId = !empty($row['stock_lot_id']) ? (int) $row['stock_lot_id'] : null;
                $rawQty = $row['allocate_qty'] ?? $row['actual_quantity'] ?? null;
                $hasQtyInput = $rawQty !== null && $rawQty !== '';
                $qty = $hasQtyInput ? (float) $rawQty : 0.0;

                // Preserve already-consumed rows untouched
                if ($consId) {
                    $existingCons = BatchMaterialConsumption::find($consId);
                    if ($existingCons && $existingCons->status === 'Consumed') {
                        continue;
                    }
                }

                if ($qty < 0) {
                    throw new RuntimeException('Allocation quantity cannot be negative.');
                }

                $matModel = Material::with('category')->find($materialId);
                $isInventoryItem = $matModel ? app(\App\Services\EligibilityService::class)->isInventoryItem($matModel) : true;

                // If user entered a quantity > 0 without selecting a lot (required for inventory items only)
                if ($isInventoryItem && !$lotId && $qty > 0) {
                    $matName = $matModel?->name ?? 'Material';
                    throw new RuntimeException("Please select a Lot Number for {$matName} before allocating quantity.");
                }

                // If user selected a lot and clicked Submit Stage with zero/empty qty
                if ($isSubmitting && $isInventoryItem && $lotId && $qty <= 0) {
                    $lotNo = StockLot::where('id', $lotId)->value('lot_number') ?? "#{$lotId}";
                    throw new RuntimeException("Allocation quantity must be greater than zero for selected lot {$lotNo}.");
                }

                if ($isInventoryItem && $lotId && $qty > 0) {
                    if (!isset($requestedQtyByLot[$lotId])) {
                        $requestedQtyByLot[$lotId] = [
                            'qty' => 0.0,
                            'material_id' => $materialId,
                        ];
                    }
                    $requestedQtyByLot[$lotId]['qty'] += $qty;
                }

                if (!$isInventoryItem) {
                    $lotId = null;
                }

                // Keep rows that have either a lot selected or qty > 0 (or existing draft row id if clearing)
                if ($lotId || $qty > 0) {
                    $resolvedUomId = !empty($row['uom_id']) ? (int) $row['uom_id'] : (Material::where('id', $materialId)->value('base_uom_id') ?? $batch->uom_id ?? Uom::value('id'));
                    if ($hasQtyInput && $qty > 0) {
                        \App\Rules\UomDecimalPrecision::check(
                            $rawQty,
                            $resolvedUomId,
                            function ($msg) {
                                throw new RuntimeException($msg);
                            }
                        );
                    }
                    $normalized[] = [
                        'id' => $consId,
                        'material_id' => $materialId,
                        'stock_lot_id' => $lotId,
                        'allocate_qty' => $qty,
                        'uom_id' => $resolvedUomId,
                        'remarks' => $row['remarks'] ?? null,
                    ];
                }
            }
        }

        // Lock and validate each referenced StockLot against actual DB available_qty
        foreach ($requestedQtyByLot as $lotId => $info) {
            $lot = StockLot::where('id', $lotId)->lockForUpdate()->first();
            if (!$lot) {
                throw new RuntimeException('Selected stock lot does not exist or is unavailable.');
            }
            $this->stockService->validateLotAvailableForConsumption($lot, (float) $info['qty'], (int) $info['material_id']);
        }

        return $normalized;
    }

    protected function persistStageData(Request $request, Batch $batch, BatchStageExecution $stageExecution, ?array $validatedAllocations = null): void
    {
        // 1. Update Equipment, Hold Time & Clearance (Section A)
        if ($request->has('equipment_id')) {
            $stageExecution->equipment_id = $request->input('equipment_id') ?: null;
        }
        if ($request->has('line_clearance_by') || $request->has('actual_operator_name')) {
            $stageExecution->actual_operator_name = $request->input('line_clearance_by') ?? $request->input('actual_operator_name') ?? $stageExecution->actual_operator_name;
        }
        if ($request->has('operator_count')) {
            $stageExecution->operator_count = $request->input('operator_count', $stageExecution->operator_count);
        }
        if ($request->has('actual_hold_time_minutes')) {
            $holdVal = $request->input('actual_hold_time_minutes');
            $stageExecution->actual_hold_time_minutes = ($holdVal !== null && $holdVal !== '') ? (int) $holdVal : null;
        }
        if ($request->has('supervisor_remarks')) {
            $stageExecution->supervisor_remarks = $request->input('supervisor_remarks');
        }
        $stageExecution->save();

        // 2. Update Activities (timings)
        $activities = $request->input('activities', []);
        foreach ($activities as $actId => $data) {
            $act = BatchActivityExecution::find($data['id'] ?? $actId);
            if ($act && $act->batch_stage_execution_id === $stageExecution->id) {
                $startDt = !empty($data['start_datetime']) ? $data['start_datetime'] : null;
                $endDt = !empty($data['end_datetime']) ? $data['end_datetime'] : null;
                $act->start_datetime = $startDt;
                $act->end_datetime = $endDt;
                if (array_key_exists('operator_name', $data)) {
                    $act->operator_name = $data['operator_name'];
                }
                if (array_key_exists('remarks', $data)) {
                    $act->remarks = $data['remarks'];
                }

                if ($startDt && $endDt) {
                    $act->status = 'Completed';
                    $act->actual_duration_minutes = max(0, Carbon::parse($startDt)->diffInMinutes(Carbon::parse($endDt), false));
                } elseif ($startDt) {
                    $act->status = 'In Progress';
                    $act->actual_duration_minutes = 0;
                } else {
                    $act->status = 'Pending';
                    $act->actual_duration_minutes = 0;
                }
                $act->save();
            }
        }

        // 3. Update Parameters / Readings (Section C) — never auto-correct out-of-range readings!
        $logReading = $request->boolean('log_reading');
        $parameters = $request->input('parameters', []);
        foreach ($parameters as $key => $data) {
            $readingId = $data['id'] ?? $key;
            $reading = BatchParameterReading::find($readingId);
            if ($reading && $reading->batch_stage_execution_id === $stageExecution->id) {
                $valInput = $data['actual_value'] ?? $data['logged_value'] ?? null;
                $reading->actual_value = ($valInput !== '' && $valInput !== null) ? (string) $valInput : null;
                $reading->entered_at = now();
                $reading->entered_by = Auth::id();
                if (isset($data['remarks'])) {
                    $reading->remarks = $data['remarks'];
                }

                if ($reading->actual_value !== null && is_numeric($reading->actual_value)) {
                    $val = (float) $reading->actual_value;
                    $min = ($reading->min_value !== null && $reading->min_value !== '' && is_numeric($reading->min_value)) ? (float) $reading->min_value : null;
                    $max = ($reading->max_value !== null && $reading->max_value !== '' && is_numeric($reading->max_value)) ? (float) $reading->max_value : null;

                    $within = true;
                    if ($min !== null && $val < $min) {
                        $within = false;
                    }
                    if ($max !== null && $val > $max) {
                        $within = false;
                    }
                    $reading->is_within_range = $within;
                } elseif ($reading->actual_value === null) {
                    $reading->is_within_range = true;
                }

                if ($logReading && $reading->actual_value !== null && trim((string) $reading->actual_value) !== '') {
                    $history = is_array($reading->reading_history) ? $reading->reading_history : [];
                    $history[] = [
                        'value' => $reading->actual_value,
                        'is_within_range' => (bool) $reading->is_within_range,
                        'entered_at' => now()->format('d-m-Y H:i:s'),
                        'entered_by' => Auth::user()?->name ?? 'Operator',
                    ];
                    $reading->reading_history = $history;
                }

                $reading->save();
            }
        }

        // 4. Update Material Lot Allocations & Draft Consumptions (Section D)
        if ($request->has('material_allocations')) {
            $rowsToSync = $validatedAllocations ?? [];
            $keptIds = [];

            foreach ($rowsToSync as $item) {
                $cons = null;
                if (!empty($item['id'])) {
                    $candidate = BatchMaterialConsumption::where('batch_id', $batch->id)
                        ->where('recipe_stage_id', $stageExecution->recipe_stage_id)
                        ->where('id', $item['id'])
                        ->first();
                    if ($candidate && $candidate->status !== 'Consumed') {
                        $cons = $candidate;
                    }
                }

                $qty = (float) $item['allocate_qty'];

                if ($cons) {
                    $cons->batch_stage_execution_id = $stageExecution->id;
                    $cons->material_id = $item['material_id'];
                    $cons->stock_lot_id = $item['stock_lot_id'];
                    $cons->allocated_qty = $qty;
                    $cons->actual_consumed_qty = $qty;
                    $cons->net_consumed_qty = max(0, $qty - (float) $cons->returned_qty);
                    $cons->uom_id = $item['uom_id'];
                    $cons->remarks = $item['remarks'];
                    $cons->status = 'Draft';
                    $cons->entered_by = Auth::id() ?? $cons->entered_by ?? 1;
                    $cons->save();
                } else {
                    $cons = BatchMaterialConsumption::create([
                        'batch_id' => $batch->id,
                        'recipe_stage_id' => $stageExecution->recipe_stage_id,
                        'batch_stage_execution_id' => $stageExecution->id,
                        'material_id' => $item['material_id'],
                        'stock_lot_id' => $item['stock_lot_id'],
                        'allocated_qty' => $qty,
                        'actual_consumed_qty' => $qty,
                        'returned_qty' => 0,
                        'net_consumed_qty' => $qty,
                        'uom_id' => $item['uom_id'],
                        'remarks' => $item['remarks'],
                        'status' => 'Draft',
                        'entered_by' => Auth::id() ?? 1,
                    ]);
                }

                $keptIds[] = $cons->id;
            }

            // Remove deleted draft rows for this stage execution (preventing duplicate/stale drafts)
            BatchMaterialConsumption::where('batch_id', $batch->id)
                ->where('recipe_stage_id', $stageExecution->recipe_stage_id)
                ->where(function ($q) use ($stageExecution) {
                    $q->where('batch_stage_execution_id', $stageExecution->id)
                        ->orWhereNull('batch_stage_execution_id');
                })
                ->where('status', 'Draft')
                ->when(!empty($keptIds), fn ($q) => $q->whereNotIn('id', $keptIds))
                ->delete();
        } else {
            // Legacy flat materials payload fallback
            $materialsInput = $request->input('materials', []);
            foreach ($materialsInput as $key => $mData) {
                $consId = $mData['id'] ?? $key;
                $cons = BatchMaterialConsumption::find($consId);
                if ($cons && $cons->batch_id === $batch->id && $cons->status !== 'Consumed') {
                    $actualQty = isset($mData['actual_quantity']) && $mData['actual_quantity'] !== ''
                        ? (float) $mData['actual_quantity']
                        : 0.0;
                    if ($actualQty < 0) {
                        throw new RuntimeException('Allocation quantity cannot be negative.');
                    }
                    $cons->batch_stage_execution_id = $stageExecution->id;
                    $cons->actual_consumed_qty = $actualQty;
                    $cons->net_consumed_qty = max(0, $actualQty - (float) $cons->returned_qty);
                    $cons->entered_by = Auth::id() ?? $cons->entered_by;
                    $cons->save();
                }
            }
        }

        // 5. Update Output Materials (Section E)
        $defaultUomId = $batch->uom_id ?? Uom::value('id');
        $ltrUomId = Uom::where('uom_code', 'LTR')->value('id') ?? $defaultUomId;
        $kgUomId = Uom::where('uom_code', 'KG')->value('id') ?? $defaultUomId;

        if ($request->has('stage_outputs')) {
            $stageOutputs = $request->input('stage_outputs', []);
            foreach ($stageOutputs as $outData) {
                if (!is_array($outData)) {
                    continue;
                }
                $qtyVal = $outData['actual_qty'] ?? null;
                $qty = ($qtyVal !== null && $qtyVal !== '') ? (float) $qtyVal : 0.0;
                if ($qty < 0) {
                    throw new RuntimeException('Output quantity cannot be negative.');
                }

                $outId = !empty($outData['id']) ? (int) $outData['id'] : null;
                $outType = $outData['output_type'] ?? 'WIP';
                $outName = $outData['output_name'] ?? 'Stage Output';
                $matId = !empty($outData['material_id']) ? (int) $outData['material_id'] : null;
                $prodId = !empty($outData['product_id']) ? (int) $outData['product_id'] : null;
                $uomId = !empty($outData['uom_id']) ? (int) $outData['uom_id'] : $defaultUomId;

                if ($qtyVal !== null && $qtyVal !== '' && $qty > 0) {
                    \App\Rules\UomDecimalPrecision::check(
                        $qtyVal,
                        $uomId,
                        function ($msg) {
                            throw new RuntimeException($msg);
                        }
                    );
                }

                $existingOut = $outId
                    ? BatchStageOutput::where('batch_stage_execution_id', $stageExecution->id)->find($outId)
                    : BatchStageOutput::where('batch_stage_execution_id', $stageExecution->id)
                        ->where('output_type', $outType)
                        ->where('output_name', $outName)
                        ->first();

                if ($qty > 0) {
                    if ($existingOut) {
                        $existingOut->update([
                            'actual_qty' => $qty,
                            'uom_id' => $uomId,
                            'material_id' => $matId,
                            'product_id' => $prodId,
                        ]);
                    } else {
                        BatchStageOutput::create([
                            'batch_stage_execution_id' => $stageExecution->id,
                            'output_type' => $outType,
                            'material_id' => $matId,
                            'product_id' => $prodId,
                            'output_name' => $outName,
                            'actual_qty' => $qty,
                            'uom_id' => $uomId,
                            'destination_warehouse_id' => !empty($outData['destination_warehouse_id']) ? (int) $outData['destination_warehouse_id'] : null,
                            'qc_required' => !empty($outData['qc_required']),
                        ]);
                    }
                } elseif ($existingOut) {
                    $existingOut->update(['actual_qty' => 0]);
                }
            }
        }

        if ($request->has('output_quantity')) {
            $outQty = (float) $request->input('output_quantity', 0);
            $maxSeq = (int) $batch->stageExecutions()->max('sequence_no');
            $outType = ($stageExecution->sequence_no >= $maxSeq) ? 'Finished' : 'WIP';
            $existingOut = BatchStageOutput::where('batch_stage_execution_id', $stageExecution->id)
                ->where('output_type', $outType)
                ->first();
            if ($outQty > 0) {
                BatchStageOutput::updateOrCreate(
                    [
                        'batch_stage_execution_id' => $stageExecution->id,
                        'output_type' => $outType,
                    ],
                    [
                        'product_id' => $outType === 'Finished' ? $batch->product_id : null,
                        'output_name' => $outType === 'Finished' ? ($batch->product->name ?? 'Finished Extract') : ($stageExecution->stage_name . ' Intermediate'),
                        'actual_qty' => $outQty,
                        'uom_id' => $defaultUomId,
                    ]
                );
            } elseif ($existingOut) {
                $existingOut->actual_qty = 0;
                $existingOut->save();
            }
        }

        if ($request->has('solvent_recovered_qty')) {
            $solvQty = (float) $request->input('solvent_recovered_qty', 0);
            $existingSolv = BatchStageOutput::where('batch_stage_execution_id', $stageExecution->id)
                ->where('output_type', 'Recovered')
                ->first();
            if ($solvQty > 0) {
                $solventMatId = Material::whereHas('category', fn($q) => $q->where('production_consumption_applicable', true)->where('production_output_applicable', true))->value('id');
                BatchStageOutput::updateOrCreate(
                    [
                        'batch_stage_execution_id' => $stageExecution->id,
                        'output_type' => 'Recovered',
                    ],
                    [
                        'material_id' => $solventMatId,
                        'output_name' => 'Recovered Solvent',
                        'actual_qty' => $solvQty,
                        'uom_id' => $ltrUomId,
                    ]
                );
            } elseif ($existingSolv) {
                $existingSolv->actual_qty = 0;
                $existingSolv->save();
            }
        }

        if ($request->has('spent_herb_qty')) {
            $spentQty = (float) $request->input('spent_herb_qty', 0);
            $existingSpent = BatchStageOutput::where('batch_stage_execution_id', $stageExecution->id)
                ->where('output_type', 'Spent')
                ->first();
            if ($spentQty > 0) {
                BatchStageOutput::updateOrCreate(
                    [
                        'batch_stage_execution_id' => $stageExecution->id,
                        'output_type' => 'Spent',
                    ],
                    [
                        'output_name' => 'Spent Herb / Solid Waste',
                        'actual_qty' => $spentQty,
                        'uom_id' => $kgUomId,
                    ]
                );
            } elseif ($existingSpent) {
                $existingSpent->actual_qty = 0;
                $existingSpent->save();
            }
        }
    }

    /**
     * Deduct inventory for all pending Draft consumptions on this stage execution (idempotent).
     */
    protected function deductStageInventory(Batch $batch, BatchStageExecution $lockedExec): void
    {
        if ($lockedExec->inventory_deducted_at !== null) {
            return;
        }

        $draftConsumptions = BatchMaterialConsumption::where('batch_id', $batch->id)
            ->where('recipe_stage_id', $lockedExec->recipe_stage_id)
            ->where(function ($q) use ($lockedExec) {
                $q->where('batch_stage_execution_id', $lockedExec->id)
                    ->orWhereNull('batch_stage_execution_id');
            })
            ->where('status', 'Draft')
            ->where('actual_consumed_qty', '>', 0)
            ->lockForUpdate()
            ->get();

        $batchRef = $batch->batch_number ?? $batch->batch_no ?? ('BATCH-' . $batch->id);

        foreach ($draftConsumptions as $cons) {
            $cons->loadMissing('material.category');
            $isInventory = $cons->material ? app(\App\Services\EligibilityService::class)->isInventoryItem($cons->material) : true;
            $qty = (float) $cons->actual_consumed_qty;

            if (!$isInventory) {
                $cons->batch_stage_execution_id = $lockedExec->id;
                $cons->status = 'Consumed';
                $cons->consumed_at = now();
                $cons->entered_by = Auth::id() ?? $cons->entered_by ?? 1;
                $cons->save();
            } else {
                if (!$cons->stock_lot_id) {
                    $matName = $cons->material?->name ?? 'Material';
                    throw new RuntimeException("Please select a valid Lot Number for {$matName}.");
                }

                $qtyStr = $this->stockService->formatQty($qty);
                $remarks = "Consumed {$qtyStr} for Batch {$batchRef} - Stage {$lockedExec->stage_name} (Seq {$lockedExec->sequence_no})";

                $consumeResult = $this->stockService->consumeWithLedger(
                    (int) $cons->stock_lot_id,
                    $qty,
                    $batchRef,
                    $batch->id,
                    false,
                    $remarks,
                    (int) $cons->material_id
                );

                $cons->batch_stage_execution_id = $lockedExec->id;
                $cons->status = 'Consumed';
                $cons->consumed_at = now();
                $cons->stock_ledger_id = $consumeResult['ledger']->id;
                $cons->entered_by = Auth::id() ?? $cons->entered_by ?? 1;
                $cons->save();
            }

            // Sync BatchMaterialRequirement consumed_qty if requirement row exists
            $req = BatchMaterialRequirement::where('batch_id', $batch->id)
                ->where('recipe_stage_id', $lockedExec->recipe_stage_id)
                ->where('material_id', $cons->material_id)
                ->first();
            if ($req) {
                $req->consumed_qty = (float) $req->consumed_qty + $qty;
                $req->allocated_qty = max((float) $req->allocated_qty, (float) $req->consumed_qty);
                $req->status = 'Consumed';
                $req->save();
            }
        }

        $lockedExec->inventory_deducted_at = now();
        $lockedExec->save();
    }

    protected function buildExecutionFeedbackPayload(Batch $batch, BatchStageExecution $stageExecution, array $evaluation): array
    {
        $stageExecution->loadMissing([
            'recipeStage',
            'authorizedByUser',
            'qcRequest.submittedByUser',
            'activityExecutions',
            'parameterReadings',
        ]);

        $stageHistory = $batch->stageExecutions()
            ->where('recipe_stage_id', $stageExecution->recipe_stage_id)
            ->orderBy('execution_number')
            ->get();

        $checklistHtml = view('production.execution._checklist', [
            'batch' => $batch,
            'activeExecution' => $stageExecution,
            'completionEvaluation' => $evaluation,
            'stageHistory' => $stageHistory,
        ])->render();

        $parameterStatuses = [];
        $parameterReadings = [];
        foreach ($stageExecution->parameterReadings as $r) {
            $parameterStatuses[$r->id] = [
                'actual_value' => $r->actual_value,
                'is_within_range' => (bool) $r->is_within_range,
            ];
            $parameterReadings[$r->id] = [
                'id' => $r->id,
                'parameter_name' => $r->parameter_name,
                'min_value' => $r->min_value,
                'max_value' => $r->max_value,
                'uom' => $r->uom,
                'actual_value' => $r->actual_value,
                'is_within_range' => (bool) $r->is_within_range,
                'reading_history' => $r->reading_history ?? [],
            ];
        }

        $activityStatuses = [];
        foreach ($stageExecution->activityExecutions as $a) {
            $activityStatuses[$a->id] = $a->status;
        }

        $consumptionRows = BatchMaterialConsumption::where('batch_id', $batch->id)
            ->where('recipe_stage_id', $stageExecution->recipe_stage_id)
            ->where(function ($q) use ($stageExecution) {
                $q->where('batch_stage_execution_id', $stageExecution->id)
                    ->orWhereNull('batch_stage_execution_id');
            })
            ->orderBy('id')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'material_id' => $c->material_id,
                'stock_lot_id' => $c->stock_lot_id,
                'allocate_qty' => (float) $c->actual_consumed_qty,
                'status' => $c->status,
            ])
            ->values()
            ->all();

        return [
            'evaluation' => $evaluation,
            'checklist_html' => $checklistHtml,
            'parameter_statuses' => $parameterStatuses,
            'parameter_readings' => $parameterReadings,
            'activity_statuses' => $activityStatuses,
            'consumption_rows' => $consumptionRows,
        ];
    }

    public function saveStage(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => "Stage Locked: {$lock['tooltip']}"], 403);
            }
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        if (in_array($stageExecution->status, ['QC Pending', 'Completed', 'Approved', 'Skipped'], true)) {
            $msg = "Stage '{$stageExecution->stage_name}' is {$stageExecution->status} and cannot be edited.";
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        try {
            DB::transaction(function () use ($request, $batch, $stageExecution) {
                $validatedAllocations = $this->validateSubmittedMaterialAllocations($request, $batch, $stageExecution, false);
                $this->persistStageData($request, $batch, $stageExecution, $validatedAllocations);
            });
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'saved' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditService::log('production', $batch->batch_no ?? $batch->batch_number, 'save_stage_execution', null, null, "Saved draft for stage {$stageExecution->stage_name}");

        if ($request->expectsJson()) {
            $freshExec = $stageExecution->fresh([
                'recipeStage.activities.activity',
                'recipeStage.parameters.parameter',
                'recipeStage.inputMaterials.material',
                'recipeStage.outputMaterials',
                'recipeStage.qcTests',
                'activityExecutions.recipeStageActivity',
                'parameterReadings.recipeParameter.parameter',
                'outputs',
                'qcRequest.submittedByUser',
                'authorizedByUser',
            ]);
            $evaluation = $this->productionService->evaluateStageCompletion($freshExec);
            $payload = $this->buildExecutionFeedbackPayload($batch, $freshExec, $evaluation);

            return response()->json(array_merge([
                'success' => true,
                'saved' => true,
                'saved_at' => now()->format('H:i'),
                'message' => $request->boolean('log_reading') ? 'Parameter reading logged.' : 'Stage draft saved.',
            ], $payload));
        }

        return redirect()->route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $stageExecution->id])
            ->with('success', 'Stage draft saved.');
    }

    public function completeStage(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => "Stage Locked: {$lock['tooltip']}"], 403);
            }
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        if (in_array($stageExecution->status, ['QC Pending', 'Completed', 'Approved', 'Skipped'], true)) {
            $msg = "Stage '{$stageExecution->stage_name}' is already {$stageExecution->status}.";
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'completed' => false, 'message' => $msg], 409);
            }
            return back()->with('error', $msg);
        }

        $outputs = $request->input('outputs', []);
        $remarks = $request->input('supervisor_remarks');

        try {
            $txResult = DB::transaction(function () use ($request, $batch, $stageExecution, $outputs, $remarks) {
                $lockedExec = BatchStageExecution::where('id', $stageExecution->id)->lockForUpdate()->firstOrFail();

                if (in_array($lockedExec->status, ['QC Pending', 'Completed', 'Approved', 'Skipped'], true)) {
                    return [
                        'already_processed' => true,
                        'completed' => false,
                        'status' => $lockedExec->status,
                    ];
                }

                // Step 1: Validate material allocations against real inventory (locks lots)
                $validatedAllocations = $this->validateSubmittedMaterialAllocations($request, $batch, $lockedExec, true);

                // Step 2: Persist all on-screen data as draft first
                $this->persistStageData($request, $batch, $lockedExec, $validatedAllocations);

                // Step 3: Evaluate all completion requirements
                $freshExec = $lockedExec->fresh([
                    'recipeStage.activities.activity',
                    'recipeStage.parameters.parameter',
                    'recipeStage.inputMaterials.material',
                    'recipeStage.outputMaterials',
                    'recipeStage.qcTests',
                    'activityExecutions.recipeStageActivity',
                    'parameterReadings.recipeParameter.parameter',
                    'outputs',
                    'qcRequest.submittedByUser',
                    'authorizedByUser',
                ]);
                $evaluation = $this->productionService->evaluateStageCompletion($freshExec);

                if (!empty($evaluation['operational_unmet']) && empty($outputs)) {
                    // Keep entered draft data saved, do NOT deduct inventory or complete the stage
                    return [
                        'completed' => false,
                        'evaluation' => $evaluation,
                        'execution' => $freshExec,
                    ];
                }

                // Step 4: Atomically deduct allocated inventory & record StockLedger consumption transactions
                $this->deductStageInventory($batch, $lockedExec);

                // Step 5: Complete stage (or move to QC Pending) & unlock next stage in the same transaction
                $this->productionService->completeStage($freshExec->fresh(), $outputs, $remarks);
                $afterExec = $freshExec->fresh();

                return [
                    'completed' => true,
                    'execution' => $afterExec,
                    'evaluation' => $this->productionService->evaluateStageCompletion($afterExec),
                ];
            });

            if (!empty($txResult['already_processed'])) {
                $msg = "Stage '{$stageExecution->stage_name}' is already {$txResult['status']}.";
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'completed' => false, 'message' => $msg], 409);
                }
                return back()->with('warning', $msg);
            }

            if (!$txResult['completed']) {
                $evaluation = $txResult['evaluation'];
                $unmetCount = count($evaluation['operational_unmet']);
                $msg = "Cannot complete yet: {$unmetCount} requirement(s) not met";

                if ($request->expectsJson()) {
                    $payload = $this->buildExecutionFeedbackPayload($batch, $txResult['execution'], $evaluation);
                    return response()->json(array_merge([
                        'success' => false,
                        'saved' => true,
                        'saved_at' => now()->format('H:i'),
                        'completed' => false,
                        'unmet_count' => $unmetCount,
                        'message' => $msg,
                    ], $payload), 422);
                }

                return back()->withInput()->with('error', $msg);
            }

            $afterExec = $txResult['execution'];
            if ($afterExec->status === 'QC Pending') {
                $msg = "Stage '{$afterExec->stage_name}' submitted to QC Pending. Inventory deducted and next stage remains locked until QC Approves.";
                $redirectUrl = route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $afterExec->id]);

                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'saved' => true,
                        'completed' => true,
                        'qc_pending' => true,
                        'message' => $msg,
                        'redirect_url' => $redirectUrl,
                    ]);
                }

                return redirect($redirectUrl)->with('warning', $msg);
            }

            $msg = "Stage '{$afterExec->stage_name}' submitted successfully and inventory updated.";
            $redirectUrl = route('production.execution.show', ['batch' => $batch->id]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'saved' => true,
                    'completed' => true,
                    'qc_pending' => false,
                    'message' => $msg,
                    'redirect_url' => $redirectUrl,
                ]);
            }

            return redirect($redirectUrl)->with('success', $msg);
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                $freshExec = $stageExecution->fresh();
                $evaluation = $this->productionService->evaluateStageCompletion($freshExec);
                $unmetCount = count($evaluation['operational_unmet'] ?? []);
                $payload = $this->buildExecutionFeedbackPayload($batch, $freshExec, $evaluation);
                return response()->json(array_merge([
                    'success' => false,
                    'saved' => false,
                    'completed' => false,
                    'unmet_count' => $unmetCount,
                    'message' => $e->getMessage(),
                ], $payload), 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function addRepetition(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        $validatedAllocations = $this->validateSubmittedMaterialAllocations($request, $batch, $stageExecution, false);
        $this->persistStageData($request, $batch, $stageExecution, $validatedAllocations);
        $newExec = $this->productionService->addStageRepetition($stageExecution, Auth::id() ?? 1);

        return redirect()->route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $newExec->id])
            ->with('success', "Repetition #{$newExec->execution_number} created for {$stageExecution->stage_name}. Original execution preserved.");
    }

    public function authorizeStage(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$user || !$user->hasPermission('Authorize Stage')) {
            return response()->view('errors.403', [
                'message' => 'Operators without the Authorize Stage permission cannot self-authorize stage completion.',
                'permissionCode' => 'production.authorize_stage.approve',
            ], 403);
        }

        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        $this->productionService->authorizeStage($stageExecution, $user->id, $request->input('remarks'));

        return redirect()->route('production.execution.show', ['batch' => $batch->id, 'stage_execution_id' => $stageExecution->id])
            ->with('success', "Stage '{$stageExecution->stage_name}' authorized by {$user->name}.");
    }

    public function skipStage(Request $request, Batch $batch, BatchStageExecution $stageExecution)
    {
        $lock = $this->productionService->getStageLockState($batch, $stageExecution);
        if ($lock['locked']) {
            return response()->view('errors.403', [
                'message' => "Stage Locked: {$lock['tooltip']}",
                'permissionCode' => $lock['tooltip'],
            ], 403);
        }

        $recipeStage = $stageExecution->recipeStage;
        if (!$recipeStage || (!$recipeStage->is_optional && !$recipeStage->is_conditional)) {
            return back()->with('error', 'Only optional or conditional stages can be skipped.');
        }

        $stageExecution->status = 'Skipped';
        $stageExecution->completed_at = now();
        $stageExecution->supervisor_remarks = $request->input('reason', 'Optional/Conditional stage skipped');
        $stageExecution->save();

        AuditService::log('Production', 'Skip Stage', "Batch: {$batch->batch_number}, Stage: {$stageExecution->stage_name}", null, [
            'execution_id' => $stageExecution->id,
            'status' => 'Skipped',
        ], $stageExecution->supervisor_remarks);

        $this->productionService->unlockNextStageIfEligible($stageExecution);

        return redirect()->route('production.execution.show', ['batch' => $batch->id])
            ->with('success', "Optional/Conditional Stage '{$stageExecution->stage_name}' marked as Skipped.");
    }
}
