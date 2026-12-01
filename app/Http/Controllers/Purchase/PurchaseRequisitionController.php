<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use App\Models\StockLot;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchaseRequisitionController extends Controller
{
    protected DocumentNumberService $docService;

    public function __construct(DocumentNumberService $docService)
    {
        $this->docService = $docService;
    }

    public function index(Request $request)
    {
        $query = PurchaseRequisition::with(['plant', 'department', 'requestedByUser', 'items.material']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('pr_number', "%{$search}%")
                    ->orWhereLike('reason', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $requisitions = $query->latest()->paginate(10)->withQueryString();

        return view('purchase.requisitions.index', compact('requisitions'));
    }

    public function create()
    {
        $plants = Plant::where('status', 'Active')->get();
        $departments = Department::where('status', 'Active')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::where('status', 'Active')->with(['baseUom', 'category'])->orderBy('name')->get()
            ->filter(fn($m) => $eligibility->canPurchase($m))->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $materialStockMap = StockLot::availableStockByMaterial($materials->pluck('id')->all());

        return view('purchase.requisitions.create', compact('plants', 'departments', 'materials', 'uoms', 'materialStockMap'));
    }

    protected function requisitionValidationRules(): array
    {
        return [
            'plant_id' => 'nullable|exists:plants,id',
            'department_id' => 'required|exists:departments,id',
            'required_by_date' => 'required|date',
            'priority' => 'nullable|in:Low,Medium,High,Urgent',
            'remarks' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.available_stock' => 'nullable|numeric|min:0',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.required_date' => 'nullable|date',
            'items.*.remarks' => 'nullable|string',
        ];
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $this->requisitionValidationRules());
        $validator->after(function ($v) use ($request) {
            \App\Rules\UomDecimalPrecision::validateLines($v, (array) $request->input('items', []), 'items', 'quantity', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $items = (array) $request->input('items', []);
            $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                if ($mat && !$eligibility->canPurchase($mat)) {
                    $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase.");
                }
            }
        });
        $validated = $validator->validate();

        $prNumber = $this->docService->generate('PR');
        $liveStockMap = StockLot::availableStockByMaterial(collect($validated['items'])->pluck('material_id')->filter()->all());

        $pr = DB::transaction(function () use ($validated, $prNumber, $liveStockMap) {
            $requisition = PurchaseRequisition::create([
                'pr_number' => $prNumber,
                'request_date' => now()->toDateString(),
                'department_id' => $validated['department_id'],
                'requested_by' => Auth::id(),
                'priority' => $validated['priority'] ?? 'Medium',
                'status' => 'Draft',
                'reason' => $validated['remarks'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $availStock = $liveStockMap[$item['material_id']] ?? ($item['available_stock'] ?? 0);
                PurchaseRequisitionItem::create([
                    'purchase_requisition_id' => $requisition->id,
                    'material_id' => $item['material_id'],
                    'available_stock' => round((float) $availStock, 4),
                    'required_qty' => $item['quantity'],
                    'uom_id' => $item['uom_id'],
                    'required_date' => $item['required_date'] ?? $validated['required_by_date'],
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            AuditService::log('purchase', $requisition->pr_number, 'create_pr', null, $requisition->toArray(), 'Created purchase requisition');
            return $requisition;
        });

        return redirect()->route('purchase.requisitions.show', $pr->id)->with('success', "Purchase Requisition {$pr->pr_number} created.");
    }

    public function show(PurchaseRequisition $requisition)
    {
        $requisition->load(['plant', 'department', 'requestedByUser', 'approvedByUser', 'items.material', 'items.uom']);
        $liveStockMap = StockLot::availableStockByMaterial($requisition->items->pluck('material_id')->filter()->all());
        return view('purchase.requisitions.show', compact('requisition', 'liveStockMap'));
    }

    public function edit(PurchaseRequisition $requisition)
    {
        if (!in_array($requisition->status, ['Draft', 'Rejected'])) {
            return redirect()->route('purchase.requisitions.show', $requisition->id)->with('warning', 'Only Draft or Rejected requisitions can be edited.');
        }

        $requisition->load('items');
        $existingMatIds = $requisition->items->pluck('material_id')->filter()->all();
        $plants = Plant::where('status', 'Active')->get();
        $departments = Department::where('status', 'Active')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with(['baseUom', 'category'])
            ->where(function ($q) use ($existingMatIds) {
                $q->where('status', 'Active');
                if (!empty($existingMatIds)) {
                    $q->orWhereIn('id', $existingMatIds);
                }
            })
            ->orderBy('name')
            ->get()
            ->filter(fn($m) => in_array($m->id, $existingMatIds, true) || $eligibility->canPurchase($m))
            ->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $materialStockMap = StockLot::availableStockByMaterial($materials->pluck('id')->all());

        return view('purchase.requisitions.edit', compact('requisition', 'plants', 'departments', 'materials', 'uoms', 'materialStockMap'));
    }

    public function update(Request $request, PurchaseRequisition $requisition)
    {
        if (!in_array($requisition->status, ['Draft', 'Rejected'])) {
            return back()->with('error', 'Only Draft or Rejected requisitions can be updated.');
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $this->requisitionValidationRules());
        $validator->after(function ($v) use ($request, $requisition) {
            \App\Rules\UomDecimalPrecision::validateLines($v, (array) $request->input('items', []), 'items', 'quantity', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $items = (array) $request->input('items', []);
            $existingMatIds = $requisition->items()->pluck('material_id')->filter()->all();
            $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                if ($mat && !in_array($mat->id, $existingMatIds, true) && !$eligibility->canPurchase($mat)) {
                    $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase.");
                }
            }
        });
        $validated = $validator->validate();
        $liveStockMap = StockLot::availableStockByMaterial(collect($validated['items'])->pluck('material_id')->filter()->all());

        DB::transaction(function () use ($requisition, $validated, $liveStockMap) {
            $requisition->update([
                'department_id' => $validated['department_id'],
                'priority' => $validated['priority'] ?? $requisition->priority ?? 'Medium',
                'reason' => $validated['remarks'] ?? null,
            ]);

            // Replace items
            $requisition->items()->delete();
            foreach ($validated['items'] as $item) {
                $availStock = $liveStockMap[$item['material_id']] ?? ($item['available_stock'] ?? 0);
                PurchaseRequisitionItem::create([
                    'purchase_requisition_id' => $requisition->id,
                    'material_id' => $item['material_id'],
                    'available_stock' => round((float) $availStock, 4),
                    'required_qty' => $item['quantity'],
                    'uom_id' => $item['uom_id'],
                    'required_date' => $item['required_date'] ?? $validated['required_by_date'],
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            AuditService::log('purchase', $requisition->pr_number, 'update_pr', null, null, 'Updated purchase requisition');
        });

        return redirect()->route('purchase.requisitions.show', $requisition->id)->with('success', 'Purchase Requisition updated.');
    }

    public function destroy(PurchaseRequisition $requisition)
    {
        if (!in_array($requisition->status, ['Draft', 'Rejected'])) {
            return back()->with('error', 'Only Draft or Rejected requisitions can be deleted.');
        }

        try {
            $code = $requisition->pr_number;
            $requisition->items()->delete();
            $requisition->delete();

            AuditService::log('purchase', $code, 'delete_pr', null, null, 'Deleted purchase requisition');

            return redirect()->route('purchase.requisitions.index')->with('success', 'Purchase Requisition deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }
    }

    public function submit(PurchaseRequisition $requisition)
    {
        if ($requisition->status !== 'Draft') {
            return back()->with('error', 'Only Draft requisitions can be submitted.');
        }

        $requisition->status = 'Submitted';
        $requisition->save();

        AuditService::log('purchase', $requisition->pr_number, 'submit_pr', null, null, 'Submitted PR for approval');

        return redirect()->route('purchase.requisitions.show', $requisition->id)->with('success', 'Requisition submitted for approval.');
    }

    public function approve(PurchaseRequisition $requisition)
    {
        if (!in_array($requisition->status, ['Submitted', 'Pending Approval'])) {
            return back()->with('error', 'Only Submitted requisitions can be approved.');
        }

        $requisition->status = 'Approved';
        $requisition->approved_by = Auth::id();
        $requisition->approved_at = now();
        $requisition->save();

        AuditService::log('purchase', $requisition->pr_number, 'approve_pr', null, null, 'Approved PR');

        return redirect()->route('purchase.requisitions.show', $requisition->id)->with('success', 'Purchase Requisition approved.');
    }

    public function reject(Request $request, PurchaseRequisition $requisition)
    {
        $request->validate(['reason' => 'nullable|string|max:500']);

        $requisition->status = 'Rejected';
        if ($request->filled('reason')) {
            $requisition->reason = ($requisition->reason ? $requisition->reason . "\n" : '') . "Rejection reason: " . $request->input('reason');
        }
        $requisition->save();

        AuditService::log('purchase', $requisition->pr_number, 'reject_pr', null, ['reason' => $request->input('reason')], 'Rejected PR');

        return redirect()->route('purchase.requisitions.show', $requisition->id)->with('success', 'Purchase Requisition rejected.');
    }

    public function convertToPo(PurchaseRequisition $requisition)
    {
        if ($requisition->status !== 'Approved') {
            return back()->with('error', 'Only Approved requisitions can be converted to Purchase Orders.');
        }

        return redirect()->route('purchase.orders.create', ['pr_id' => $requisition->id]);
    }
}
