<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\CompanyGstRegistration;
use App\Models\CompanySetting;
use App\Models\Material;
use App\Models\Plant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequisition;
use App\Models\Supplier;
use App\Models\SupplierGstRegistration;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\GstRegistrationManager;
use App\Services\GstTaxTypeResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    protected DocumentNumberService $docService;
    protected GstTaxTypeResolver $gstResolver;

    public function __construct(DocumentNumberService $docService, GstTaxTypeResolver $gstResolver)
    {
        $this->docService = $docService;
        $this->gstResolver = $gstResolver;
    }

    public function index(Request $request)
    {
        $query = PurchaseOrder::with(['supplier', 'plant', 'items.material']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'like', "%{$search}%")
                    ->orWhereHas('supplier', function ($sq) use ($search) {
                        $sq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($supplierId = $request->input('supplier_id')) {
            $query->where('supplier_id', $supplierId);
        }

        $orders = $query->latest()->paginate(10)->withQueryString();
        $suppliers = Supplier::where('status', 'Active')->orderBy('name')->get();

        return view('purchase.orders.index', compact('orders', 'suppliers'));
    }

    public function create(Request $request)
    {
        $suppliers = Supplier::where('status', 'Active')->orderBy('name')->get();
        $plants = Plant::where('status', 'Active')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::where('status', 'Active')->with(['baseUom', 'category'])->orderBy('name')->get()
            ->filter(fn($m) => $eligibility->canPurchase($m))->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();

        $fromPr = null;
        if ($prId = $request->input('pr_id')) {
            $fromPr = PurchaseRequisition::with('items.material')->find($prId);
        }

        $companyRegistrations = CompanyGstRegistration::with('state')->where('status', 'Active')->orderByDesc('is_default')->orderBy('id')->get();
        $supplierRegistrationsByParty = GstRegistrationManager::activeRegistrationsMap(SupplierGstRegistration::class, 'supplier_id');

        return view('purchase.orders.create', compact('suppliers', 'plants', 'materials', 'uoms', 'fromPr', 'companyRegistrations', 'supplierRegistrationsByParty'));
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'supplier_id' => 'required|exists:suppliers,id',
            'plant_id' => 'nullable|exists:plants,id',
            'company_gst_registration_id' => 'nullable|exists:company_gst_registrations,id',
            'party_gst_registration_id' => 'nullable|exists:supplier_gst_registrations,id',
            'pr_id' => 'nullable|exists:purchase_requisitions,id',
            'purchase_requisition_id' => 'nullable|exists:purchase_requisitions,id',
            'order_date' => 'nullable|date',
            'expected_delivery_date' => 'nullable|date',
            'delivery_date' => 'nullable|date',
            'payment_terms' => 'nullable|string|max:100',
            'delivery_terms' => 'nullable|string',
            'billing_address' => 'nullable|string',
            'shipping_address' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'nullable|numeric|min:0.001',
            'items.*.ordered_qty' => 'nullable|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $validator->after(function ($v) use ($request) {
            $items = (array) $request->input('items', []);
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'quantity', 'uom_id');
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'ordered_qty', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                if ($mat && !$eligibility->canPurchase($mat)) {
                    $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase.");
                }
            }
        });
        $validated = $validator->validate();

        $subtotal = 0;
        $taxTotal = 0;
        $lineRates = [];
        $gstOverrides = [];
        $poMaterials = Material::whereIn('id', collect($validated['items'])->pluck('material_id')->filter())->get()->keyBy('id');
        foreach ($validated['items'] as $idx => $item) {
            $qty = (float) ($item['quantity'] ?? $item['ordered_qty'] ?? 0);
            $lineSub = round($qty * (float) $item['unit_price'], 2);
            $matObj = $poMaterials->get($item['material_id']);
            $defaultGst = $matObj ? $matObj->effectiveGstRate() : 0.0;
            $taxRate = isset($item['tax_percent']) && $item['tax_percent'] !== '' && $item['tax_percent'] !== null
                ? (float) $item['tax_percent']
                : $defaultGst;
            if ($matObj && $matObj->gst_applicable && abs($taxRate - $defaultGst) > 0.001) {
                $gstOverrides[] = "Line " . ($idx + 1) . " ({$matObj->material_code}): {$defaultGst}% -> {$taxRate}%";
            }
            $lineTax = round($lineSub * ($taxRate / 100), 2);

            $subtotal += $lineSub;
            $taxTotal += $lineTax;
            $lineRates[] = [
                'material_id' => (int) $item['material_id'],
                'hsn_code'    => $matObj?->hsn_code,
                'tax_percent' => $taxRate,
                'taxable'     => $lineSub,
                'tax'         => $lineTax,
            ];
        }

        $supplier = Supplier::with('activeCommercialTerm')->findOrFail($validated['supplier_id']);
        if ($supplier->effective_status !== 'Active') {
            $msg = "Supplier '{$supplier->name}' is {$supplier->effective_status} and cannot be selected for new Purchase Orders.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'errors' => ['supplier_id' => [$msg]]], 422)
                : back()->withInput()->withErrors(['supplier_id' => $msg]);
        }

        $supplierTerm = $supplier->activeCommercialTerm;
        $defaultPaymentTerms = $supplierTerm?->payment_terms ?? $supplier->payment_terms;
        if (empty($validated['payment_terms']) && $defaultPaymentTerms) {
            $validated['payment_terms'] = $defaultPaymentTerms;
        }
        if (empty($validated['delivery_terms']) && $supplierTerm?->delivery_terms) {
            $validated['delivery_terms'] = $supplierTerm->delivery_terms;
        }
        $paymentOverrideReason = null;
        if (!empty($defaultPaymentTerms) && !empty($validated['payment_terms']) && trim((string) $validated['payment_terms']) !== trim((string) $defaultPaymentTerms)) {
            $paymentOverrideReason = "Payment terms overridden from '{$defaultPaymentTerms}' to '{$validated['payment_terms']}'";
        }

        $creditWarning = null;
        if ($supplierTerm && $supplierTerm->credit_limit !== null && (float) $supplierTerm->credit_limit > 0) {
            $invoiced = (float) \App\Models\PurchaseInvoice::where('supplier_id', $supplier->id)->sum('total_amount');
            $paid = (float) \App\Models\SupplierPayment::where('supplier_id', $supplier->id)->sum('amount');
            $projected = max(0, (float) ($supplier->opening_balance ?? 0) + $invoiced - $paid) + $subtotal + $taxTotal;
            if ($projected > (float) $supplierTerm->credit_limit) {
                $action = \App\Models\SystemSetting::getVal('supplier_credit_limit_action', 'Warn');
                $limitMsg = "Projected supplier balance (₹" . number_format($projected, 2) . ") exceeds approved credit limit (₹" . number_format((float) $supplierTerm->credit_limit, 2) . ").";
                if ($action === 'Block') {
                    return $request->expectsJson()
                        ? response()->json(['message' => $limitMsg, 'errors' => ['supplier_id' => [$limitMsg]]], 422)
                        : back()->withInput()->withErrors(['supplier_id' => $limitMsg]);
                } elseif ($action === 'Warn') {
                    $creditWarning = $limitMsg;
                }
            }
        }

        try {
            $gst = $this->gstResolver->resolveForPurchase(
                !empty($validated['company_gst_registration_id']) ? (int) $validated['company_gst_registration_id'] : null,
                $supplier,
                !empty($validated['party_gst_registration_id']) ? (int) $validated['party_gst_registration_id'] : null,
                $subtotal,
                $taxTotal,
                $lineRates
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['_general' => [$e->getMessage()]]], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        $poNumber = $this->docService->generate('PO');

        $po = DB::transaction(function () use ($validated, $poNumber, $subtotal, $taxTotal, $gst, $poMaterials, $gstOverrides, $paymentOverrideReason, $defaultPaymentTerms) {
            $grandTotal = $subtotal + $taxTotal;
            $prId = $validated['pr_id'] ?? $validated['purchase_requisition_id'] ?? null;
            $poDate = $validated['order_date'] ?? now()->toDateString();
            $expectedDelivery = $validated['expected_delivery_date'] ?? $validated['delivery_date'] ?? null;
            $terms = $validated['delivery_terms'] ?? $validated['notes'] ?? null;
            $plant = !empty($validated['plant_id']) ? Plant::find($validated['plant_id']) : null;
            $deliveryAddress = $validated['shipping_address'] ?? ($plant ? $plant->name : null);

            $order = PurchaseOrder::create([
                'po_number' => $poNumber,
                'purchase_requisition_id' => $prId,
                'supplier_id' => $validated['supplier_id'],
                'company_gst_registration_id' => $gst['company_gst_registration_id'],
                'party_gst_registration_id' => $gst['party_gst_registration_id'],
                'place_of_supply_state_id' => $gst['place_of_supply_state_id'],
                'tax_type' => $gst['tax_type'],
                'tax_snapshot' => $gst['snapshot'],
                'po_date' => $poDate,
                'expected_delivery_date' => $expectedDelivery,
                'delivery_address' => $deliveryAddress,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'terms_conditions' => $terms,
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'taxable_amount' => $subtotal,
                'cgst_amount' => $gst['cgst_amount'],
                'sgst_amount' => $gst['sgst_amount'],
                'igst_amount' => $gst['igst_amount'],
                'total_amount' => $grandTotal,
                'status' => 'Draft',
            ]);

            foreach ($validated['items'] as $item) {
                $qty = (float) ($item['quantity'] ?? $item['ordered_qty'] ?? 0);
                $rate = (float) $item['unit_price'];
                $lineSub = round($qty * $rate, 2);
                $matObj = $poMaterials->get($item['material_id']);
                $defaultGst = $matObj ? $matObj->effectiveGstRate() : 0.0;
                $taxRate = isset($item['tax_percent']) && $item['tax_percent'] !== '' && $item['tax_percent'] !== null
                    ? (float) $item['tax_percent']
                    : $defaultGst;
                $lineTax = round($lineSub * ($taxRate / 100), 2);

                PurchaseOrderItem::create([
                    'purchase_order_id' => $order->id,
                    'material_id' => $item['material_id'],
                    'quantity' => $qty,
                    'received_qty' => 0,
                    'uom_id' => $item['uom_id'],
                    'rate' => $rate,
                    'discount_percent' => 0,
                    'taxable_amount' => $lineSub,
                    'gst_rate' => $taxRate,
                    'gst_amount' => $lineTax,
                    'total_amount' => $lineSub + $lineTax,
                ]);
            }

            if (!empty($gstOverrides)) {
                AuditService::log('purchase', $order->po_number, 'gst_rate_override', null, ['overrides' => $gstOverrides], 'PO line GST rate differed from Material Master default');
            }
            if ($paymentOverrideReason) {
                AuditService::log('purchase', $order->po_number, 'payment_terms_override', ['default' => $defaultPaymentTerms], ['override' => $validated['payment_terms']], $paymentOverrideReason);
            }
            AuditService::log('purchase', $order->po_number, 'create_po', null, $order->toArray(), 'Created purchase order');
            return $order;
        });

        $redirect = redirect()->route('purchase.orders.show', $po->id)->with('success', "Purchase Order {$po->po_number} created.");
        if ($creditWarning) {
            $redirect->with('warning', $creditWarning);
        }
        return $redirect;
    }

    public function show(PurchaseOrder $order)
    {
        $order->load(['supplier', 'plant', 'items.material', 'items.uom', 'grns']);
        return view('purchase.orders.show', compact('order'));
    }

    public function edit(PurchaseOrder $order)
    {
        if ($order->status !== 'Draft') {
            return redirect()->route('purchase.orders.show', $order->id)->with('warning', 'Only Draft purchase orders can be edited.');
        }

        $order->load('items');
        $existingMatIds = $order->items->pluck('material_id')->filter()->all();
        $suppliers = Supplier::where('status', 'Active')->orderBy('name')->get();
        $plants = Plant::where('status', 'Active')->get();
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
        $companyRegistrations = CompanyGstRegistration::with('state')
            ->where(fn($q) => $q->where('status', 'Active')->when($order->company_gst_registration_id, fn($sq) => $sq->orWhere('id', $order->company_gst_registration_id)))
            ->orderByDesc('is_default')->orderBy('id')->get();
        $supplierRegistrationsByParty = GstRegistrationManager::activeRegistrationsMap(SupplierGstRegistration::class, 'supplier_id', $order->party_gst_registration_id);

        return view('purchase.orders.edit', compact('order', 'suppliers', 'plants', 'materials', 'uoms', 'companyRegistrations', 'supplierRegistrationsByParty'));
    }

    public function update(Request $request, PurchaseOrder $order)
    {
        if ($order->status !== 'Draft') {
            return back()->with('error', 'Only Draft orders can be updated.');
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'supplier_id' => 'required|exists:suppliers,id',
            'plant_id' => 'nullable|exists:plants,id',
            'company_gst_registration_id' => 'nullable|exists:company_gst_registrations,id',
            'party_gst_registration_id' => 'nullable|exists:supplier_gst_registrations,id',
            'order_date' => 'nullable|date',
            'expected_delivery_date' => 'nullable|date',
            'delivery_date' => 'nullable|date',
            'payment_terms' => 'nullable|string|max:100',
            'delivery_terms' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'nullable|numeric|min:0.001',
            'items.*.ordered_qty' => 'nullable|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $validator->after(function ($v) use ($request, $order) {
            $items = (array) $request->input('items', []);
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'quantity', 'uom_id');
            \App\Rules\UomDecimalPrecision::validateLines($v, $items, 'items', 'ordered_qty', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $existingMatIds = $order->items()->pluck('material_id')->filter()->all();
            $mats = Material::with('category')->whereIn('id', collect($items)->pluck('material_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $mat = isset($row['material_id']) ? $mats->get($row['material_id']) : null;
                if ($mat && !in_array($mat->id, $existingMatIds, true) && !$eligibility->canPurchase($mat)) {
                    $v->errors()->add("items.{$idx}.material_id", "Material '{$mat->name}' is not eligible for Purchase.");
                }
            }
        });
        $validated = $validator->validate();

        $subtotal = 0;
        $taxTotal = 0;
        $lineRates = [];
        $gstOverrides = [];
        $poMaterials = Material::whereIn('id', collect($validated['items'])->pluck('material_id')->filter())->get()->keyBy('id');
        foreach ($validated['items'] as $idx => $item) {
            $qty = (float) ($item['quantity'] ?? $item['ordered_qty'] ?? 0);
            $lineSub = round($qty * (float) $item['unit_price'], 2);
            $matObj = $poMaterials->get($item['material_id']);
            $defaultGst = $matObj ? $matObj->effectiveGstRate() : 0.0;
            $taxRate = isset($item['tax_percent']) && $item['tax_percent'] !== '' && $item['tax_percent'] !== null
                ? (float) $item['tax_percent']
                : $defaultGst;
            if ($matObj && $matObj->gst_applicable && abs($taxRate - $defaultGst) > 0.001) {
                $gstOverrides[] = "Line " . ($idx + 1) . " ({$matObj->material_code}): {$defaultGst}% -> {$taxRate}%";
            }
            $lineTax = round($lineSub * ($taxRate / 100), 2);

            $subtotal += $lineSub;
            $taxTotal += $lineTax;
            $lineRates[] = [
                'material_id' => (int) $item['material_id'],
                'hsn_code'    => $matObj?->hsn_code,
                'tax_percent' => $taxRate,
                'taxable'     => $lineSub,
                'tax'         => $lineTax,
            ];
        }

        $supplier = Supplier::with('activeCommercialTerm')->findOrFail($validated['supplier_id']);
        if ($supplier->effective_status !== 'Active') {
            $msg = "Supplier '{$supplier->name}' is {$supplier->effective_status} and cannot be selected for new Purchase Orders.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'errors' => ['supplier_id' => [$msg]]], 422)
                : back()->withInput()->withErrors(['supplier_id' => $msg]);
        }

        $supplierTerm = $supplier->activeCommercialTerm;
        $defaultPaymentTerms = $supplierTerm?->payment_terms ?? $supplier->payment_terms;
        if (empty($validated['payment_terms']) && $defaultPaymentTerms) {
            $validated['payment_terms'] = $defaultPaymentTerms;
        }
        if (empty($validated['delivery_terms']) && $supplierTerm?->delivery_terms) {
            $validated['delivery_terms'] = $supplierTerm->delivery_terms;
        }
        $paymentOverrideReason = null;
        if (!empty($defaultPaymentTerms) && !empty($validated['payment_terms']) && trim((string) $validated['payment_terms']) !== trim((string) $defaultPaymentTerms)) {
            $paymentOverrideReason = "Payment terms overridden from '{$defaultPaymentTerms}' to '{$validated['payment_terms']}'";
        }

        $creditWarning = null;
        if ($supplierTerm && $supplierTerm->credit_limit !== null && (float) $supplierTerm->credit_limit > 0) {
            $invoiced = (float) \App\Models\PurchaseInvoice::where('supplier_id', $supplier->id)->sum('total_amount');
            $paid = (float) \App\Models\SupplierPayment::where('supplier_id', $supplier->id)->sum('amount');
            $projected = max(0, (float) ($supplier->opening_balance ?? 0) + $invoiced - $paid) + $subtotal + $taxTotal;
            if ($projected > (float) $supplierTerm->credit_limit) {
                $action = \App\Models\SystemSetting::getVal('supplier_credit_limit_action', 'Warn');
                $limitMsg = "Projected supplier balance (₹" . number_format($projected, 2) . ") exceeds approved credit limit (₹" . number_format((float) $supplierTerm->credit_limit, 2) . ").";
                if ($action === 'Block') {
                    return $request->expectsJson()
                        ? response()->json(['message' => $limitMsg, 'errors' => ['supplier_id' => [$limitMsg]]], 422)
                        : back()->withInput()->withErrors(['supplier_id' => $limitMsg]);
                } elseif ($action === 'Warn') {
                    $creditWarning = $limitMsg;
                }
            }
        }

        try {
            $gst = $this->gstResolver->resolveForPurchase(
                !empty($validated['company_gst_registration_id']) ? (int) $validated['company_gst_registration_id'] : $order->company_gst_registration_id,
                $supplier,
                !empty($validated['party_gst_registration_id']) ? (int) $validated['party_gst_registration_id'] : null,
                $subtotal,
                $taxTotal,
                $lineRates
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['_general' => [$e->getMessage()]]], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        DB::transaction(function () use ($order, $validated, $subtotal, $taxTotal, $gst) {
            $expectedDelivery = $validated['expected_delivery_date'] ?? $validated['delivery_date'] ?? $order->expected_delivery_date;
            $terms = $validated['delivery_terms'] ?? $validated['notes'] ?? null;
            $plant = !empty($validated['plant_id']) ? Plant::find($validated['plant_id']) : null;

            $order->update([
                'supplier_id' => $validated['supplier_id'],
                'company_gst_registration_id' => $gst['company_gst_registration_id'],
                'party_gst_registration_id' => $gst['party_gst_registration_id'],
                'place_of_supply_state_id' => $gst['place_of_supply_state_id'],
                'tax_type' => $gst['tax_type'],
                'tax_snapshot' => $gst['snapshot'],
                'po_date' => $validated['order_date'] ?? $order->po_date ?? now()->toDateString(),
                'expected_delivery_date' => $expectedDelivery,
                'delivery_address' => $plant ? $plant->name : $order->delivery_address,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'terms_conditions' => $terms,
                'subtotal' => $subtotal,
                'taxable_amount' => $subtotal,
                'cgst_amount' => $gst['cgst_amount'],
                'sgst_amount' => $gst['sgst_amount'],
                'igst_amount' => $gst['igst_amount'],
                'total_amount' => $subtotal + $taxTotal,
            ]);

            $order->items()->delete();
            foreach ($validated['items'] as $item) {
                $qty = (float) ($item['quantity'] ?? $item['ordered_qty'] ?? 0);
                $rate = (float) $item['unit_price'];
                $lineSub = round($qty * $rate, 2);
                $taxRate = (float) ($item['tax_percent'] ?? 0);
                $lineTax = round($lineSub * ($taxRate / 100), 2);

                PurchaseOrderItem::create([
                    'purchase_order_id' => $order->id,
                    'material_id' => $item['material_id'],
                    'quantity' => $qty,
                    'received_qty' => 0,
                    'uom_id' => $item['uom_id'],
                    'rate' => $rate,
                    'discount_percent' => 0,
                    'taxable_amount' => $lineSub,
                    'gst_rate' => $taxRate,
                    'gst_amount' => $lineTax,
                    'total_amount' => $lineSub + $lineTax,
                ]);
            }

            AuditService::log('purchase', $order->po_number, 'update_po', null, null, 'Updated purchase order');
        });

        return redirect()->route('purchase.orders.show', $order->id)->with('success', 'Purchase Order updated.');
    }

    public function destroy(PurchaseOrder $order)
    {
        if ($order->status !== 'Draft') {
            return back()->with('error', 'Only Draft orders can be deleted.');
        }

        try {
            $code = $order->po_number;
            $order->items()->delete();
            $order->delete();

            AuditService::log('purchase', $code, 'delete_po', null, null, 'Deleted purchase order');

            return redirect()->route('purchase.orders.index')->with('success', 'Purchase Order deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }
    }

    public function approve(PurchaseOrder $order)
    {
        if ($order->status !== 'Draft') {
            return back()->with('error', 'Only Draft orders can be approved.');
        }

        if (empty($order->tax_snapshot)) {
            $order->load(['supplier', 'items']);
            $lineRates = $order->items->map(fn($it) => [
                'material_id' => $it->material_id,
                'tax_percent' => (float) $it->gst_rate,
                'taxable' => (float) $it->taxable_amount,
                'tax' => (float) $it->gst_amount,
            ])->all();
            $totalTax = (float) $order->cgst_amount + (float) $order->sgst_amount + (float) $order->igst_amount;
            try {
                $gst = $this->gstResolver->resolveForPurchase(
                    $order->company_gst_registration_id,
                    $order->supplier,
                    $order->party_gst_registration_id,
                    (float) $order->taxable_amount,
                    $totalTax,
                    $lineRates
                );
                $order->company_gst_registration_id = $gst['company_gst_registration_id'];
                $order->party_gst_registration_id = $gst['party_gst_registration_id'];
                $order->place_of_supply_state_id = $gst['place_of_supply_state_id'];
                $order->tax_type = $gst['tax_type'];
                $order->cgst_amount = $gst['cgst_amount'];
                $order->sgst_amount = $gst['sgst_amount'];
                $order->igst_amount = $gst['igst_amount'];
                $order->tax_snapshot = $gst['snapshot'];
            } catch (\InvalidArgumentException $e) {
                return back()->with('error', $e->getMessage());
            }
        }

        $order->status = 'Approved';
        $order->approved_by = Auth::id();
        $order->approved_at = now();
        $order->save();

        AuditService::log('purchase', $order->po_number, 'approve_po', null, null, 'Approved purchase order');

        return redirect()->route('purchase.orders.show', $order->id)->with('success', "Purchase Order {$order->po_number} approved and released for receipt.");
    }

    public function cancel(Request $request, PurchaseOrder $order)
    {
        if ($order->status === 'Completed' || $order->status === 'Cancelled') {
            return back()->with('error', 'Completed or already cancelled orders cannot be cancelled.');
        }

        $request->validate(['reason' => 'required|string|max:500']);

        $order->status = 'Cancelled';
        $order->remarks = ($order->remarks ? $order->remarks . "\n" : '') . "Cancellation reason: " . $request->input('reason');
        $order->save();

        AuditService::log('purchase', $order->po_number, 'cancel_po', null, ['reason' => $request->input('reason')], 'Cancelled PO');

        return redirect()->route('purchase.orders.show', $order->id)->with('success', 'Purchase Order cancelled.');
    }

    public function print(PurchaseOrder $order)
    {
        $order->load(['supplier', 'plant', 'items.material', 'items.uom']);
        $company = CompanySetting::first();

        $pdf = Pdf::loadView('purchase.orders.print', compact('order', 'company'));
        return $pdf->download("PO_{$order->po_number}.pdf");
    }
}
