<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Material;
use App\Models\RecoveryLot;
use App\Models\Stage;
use App\Models\Warehouse;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\RecoveryService;
use Illuminate\Http\Request;

class RecoveryController extends Controller
{
    protected RecoveryService $recoveryService;
    protected DocumentNumberService $docService;

    public function __construct(RecoveryService $recoveryService, DocumentNumberService $docService)
    {
        $this->recoveryService = $recoveryService;
        $this->docService = $docService;
    }

    public function index(Request $request)
    {
        $query = RecoveryLot::with(['sourceBatch.product', 'stage', 'warehouse', 'material', 'consumptions.consumingBatch']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('recovery_lot_number', "%{$search}%")
                  ->orWhereHas('sourceBatch', function ($bq) use ($search) {
                      $bq->whereLike('batch_number', "%{$search}%");
                  });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $recoveryLots = $query->latest()->paginate(15)->withQueryString();
        $activeBatches = Batch::latest()->get();
        $stages = Stage::where('status', 'Active')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with('category')->where('status', 'Active')->orderBy('name')->get()
            ->filter(fn($m) => $eligibility->canOutput($m) || (bool) $m->reusable_recoverable)
            ->values();
        $warehouses = Warehouse::where('status', 'Active')->get();

        return view('inventory.recovery.index', compact('recoveryLots', 'activeBatches', 'stages', 'materials', 'warehouses'));
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'source_batch_id' => 'required|exists:batches,id',
            'material_id'     => 'required|exists:materials,id',
            'generated_qty'   => 'required|numeric|min:0.001',
            'warehouse_id'    => 'required|exists:warehouses,id',
            'recovery_date'   => 'required|date',
        ]);
        $validator->after(function ($v) use ($request) {
            $mat = $request->filled('material_id')
                ? \App\Models\Material::with('category')->find($request->input('material_id'))
                : null;
            if ($mat) {
                $eligibility = app(\App\Services\EligibilityService::class);
                if (!$eligibility->canOutput($mat) && !$mat->reusable_recoverable) {
                    $v->errors()->add('material_id', "Material '{$mat->name}' is not eligible for Production Output / Recovery.");
                }
            }
            $uomId = $mat?->base_uom_id ?: \App\Models\Uom::where('uom_code', 'LTR')->value('id');
            \App\Rules\UomDecimalPrecision::check(
                $request->input('generated_qty'),
                $uomId,
                fn($msg) => $v->errors()->add('generated_qty', $msg)
            );
        });
        $validated = $validator->validate();

        $lotNo = $request->input('recovery_lot_number') ?: ('REC-' . date('Ymd') . '-' . str_pad(RecoveryLot::count() + 1, 3, '0', STR_PAD_LEFT));

        $lot = RecoveryLot::create([
            'recovery_lot_number' => $lotNo,
            'source_batch_id'     => $validated['source_batch_id'],
            'source_stage_id'     => $request->input('source_stage_id'),
            'material_id'         => $validated['material_id'],
            'generated_qty'       => $validated['generated_qty'],
            'available_qty'       => $validated['generated_qty'],
            'reserved_qty'        => 0,
            'consumed_qty'        => 0,
            'sold_qty'            => 0,
            'remaining_qty'       => $validated['generated_qty'],
            'warehouse_id'        => $validated['warehouse_id'],
            'recovery_date'       => $validated['recovery_date'],
            'qc_status'           => 'Approved',
            'status'              => 'Active',
        ]);

        AuditService::log('inventory', $lot->recovery_lot_number, 'create_recovery_lot', null, $lot->toArray(), 'Recorded recovered solvent lot');

        return redirect()->route('inventory.recovery.index')->with('success', "Recovered solvent lot '{$lot->recovery_lot_number}' recorded successfully.");
    }

    public function consume(Request $request, RecoveryLot $lot)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'consuming_batch_id' => 'required|exists:batches,id',
            'consuming_stage_id' => 'nullable|exists:stages,id',
            'quantity'           => 'required|numeric|min:0.001',
        ]);
        $validator->after(function ($v) use ($request, $lot) {
            $uomId = $lot->material?->base_uom_id ?: \App\Models\Uom::where('uom_code', 'LTR')->value('id');
            \App\Rules\UomDecimalPrecision::check(
                $request->input('quantity'),
                $uomId,
                fn($msg) => $v->errors()->add('quantity', $msg)
            );
        });
        $validated = $validator->validate();

        try {
            $this->recoveryService->consume(
                $lot->id,
                $validated['quantity'],
                $validated['consuming_batch_id'],
                $validated['consuming_stage_id'] ?? null
            );

            return redirect()->route('inventory.recovery.index')
                ->with('success', "Consumed {$validated['quantity']} L of recovered solvent from Lot {$lot->recovery_lot_number}.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
