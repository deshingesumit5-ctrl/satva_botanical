<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\CompanyGstRegistration;
use App\Models\Customer;
use App\Models\CustomerGstRegistration;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StateMaster;
use App\Models\Uom;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\GstRegistrationManager;
use App\Services\GstTaxTypeResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SalesOrderController extends Controller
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
        $query = SalesOrder::with(['customer', 'items.product']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('so_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $orders = $query->latest()->paginate(10)->withQueryString();

        return view('sales.orders.index', compact('orders'));
    }

    public function create()
    {
        $customers = Customer::where('status', 'Active')->orderBy('name')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $products = Product::where('status', 'Active')->orderBy('name')->get()
            ->filter(fn($p) => $eligibility->canSell($p))->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $companyRegistrations = CompanyGstRegistration::with('state')->where('status', 'Active')->orderByDesc('is_default')->orderBy('id')->get();
        $customerRegistrationsByParty = GstRegistrationManager::activeRegistrationsMap(CustomerGstRegistration::class, 'customer_id');
        $states = StateMaster::dropdownOptions(null, true);

        return view('sales.orders.create', compact('customers', 'products', 'uoms', 'companyRegistrations', 'customerRegistrationsByParty', 'states'));
    }

    public function store(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'customer_id' => 'required|exists:customers,id',
            'company_gst_registration_id' => 'nullable|exists:company_gst_registrations,id',
            'party_gst_registration_id' => 'nullable|exists:customer_gst_registrations,id',
            'place_of_supply_state_id' => 'nullable|exists:state_master,id',
            'order_date' => 'required|date',
            'delivery_date' => 'nullable|date|after_or_equal:order_date',
            'payment_terms' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $validator->after(function ($v) use ($request) {
            \App\Rules\UomDecimalPrecision::validateLines($v, (array) $request->input('items', []), 'items', 'quantity', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $items = (array) $request->input('items', []);
            $prods = Product::whereIn('id', collect($items)->pluck('product_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $prod = isset($row['product_id']) ? $prods->get($row['product_id']) : null;
                if ($prod && !$eligibility->canSell($prod)) {
                    $v->errors()->add("items.{$idx}.product_id", "Product '{$prod->name}' is not eligible for Sales.");
                }
            }
        });
        $validated = $validator->validate();

        $subtotal = 0;
        $taxTotal = 0;
        $lineRates = [];
        foreach ($validated['items'] as $item) {
            $lineSub = round((float) $item['quantity'] * (float) $item['unit_price'], 2);
            $taxRate = (float) ($item['tax_percent'] ?? 0);
            $lineTax = round($lineSub * ($taxRate / 100), 2);
            $subtotal += $lineSub;
            $taxTotal += $lineTax;
            $lineRates[] = ['product_id' => (int) $item['product_id'], 'tax_percent' => $taxRate, 'taxable' => $lineSub, 'tax' => $lineTax];
        }

        $customer = Customer::findOrFail($validated['customer_id']);
        try {
            $gst = $this->gstResolver->resolveForSales(
                !empty($validated['company_gst_registration_id']) ? (int) $validated['company_gst_registration_id'] : null,
                $customer,
                !empty($validated['party_gst_registration_id']) ? (int) $validated['party_gst_registration_id'] : null,
                !empty($validated['place_of_supply_state_id']) ? (int) $validated['place_of_supply_state_id'] : null,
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

        $soNumber = $this->docService->generate('SO');

        $order = DB::transaction(function () use ($validated, $soNumber, $subtotal, $taxTotal, $gst) {
            $salesOrder = SalesOrder::create([
                'so_number' => $soNumber,
                'customer_id' => $validated['customer_id'],
                'company_gst_registration_id' => $gst['company_gst_registration_id'],
                'party_gst_registration_id' => $gst['party_gst_registration_id'],
                'place_of_supply_state_id' => $gst['place_of_supply_state_id'],
                'tax_type' => $gst['tax_type'],
                'tax_snapshot' => $gst['snapshot'],
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'] ?? null,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'taxable_amount' => $subtotal,
                'cgst_amount' => $gst['cgst_amount'],
                'sgst_amount' => $gst['sgst_amount'],
                'igst_amount' => $gst['igst_amount'],
                'total_amount' => $subtotal + $taxTotal,
                'status' => 'Draft',
                'created_by' => Auth::id(),
            ]);

            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $rate = (float) $item['unit_price'];
                $qty = (float) $item['quantity'];
                $lineSub = round($qty * $rate, 2);
                $taxRate = (float) ($item['tax_percent'] ?? 0);
                $lineTax = round($lineSub * ($taxRate / 100), 2);

                SalesOrderItem::create([
                    'sales_order_id' => $salesOrder->id,
                    'product_id' => $product->id,
                    'item_name' => $product->name,
                    'quantity' => $qty,
                    'dispatched_qty' => 0,
                    'uom_id' => $item['uom_id'],
                    'rate' => $rate,
                    'discount_percent' => 0,
                    'taxable_amount' => $lineSub,
                    'gst_rate' => $taxRate,
                    'gst_amount' => $lineTax,
                    'total_amount' => $lineSub + $lineTax,
                ]);
            }

            AuditService::log('sales', $salesOrder->so_number, 'create_sales_order', null, $salesOrder->toArray(), 'Created sales order');
            return $salesOrder;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Sales Order {$order->so_number} created.",
                'redirect' => route('sales.orders.index'),
            ]);
        }

        return redirect()->route('sales.orders.show', $order->id)->with('success', "Sales Order {$order->so_number} created.");
    }

    public function show(SalesOrder $order)
    {
        $order->load(['customer', 'items.product.baseUom', 'items.uom', 'dispatches']);
        return view('sales.orders.show', compact('order'));
    }

    public function edit(SalesOrder $order)
    {
        if ($order->status !== 'Draft') {
            return redirect()->route('sales.orders.show', $order->id)->with('warning', 'Only Draft sales orders can be edited.');
        }

        $order->load('items');
        $existingProdIds = $order->items->pluck('product_id')->filter()->all();
        $customers = Customer::where('status', 'Active')->orderBy('name')->get();
        $eligibility = app(\App\Services\EligibilityService::class);
        $products = Product::where(function ($q) use ($existingProdIds) {
                $q->where('status', 'Active');
                if (!empty($existingProdIds)) {
                    $q->orWhereIn('id', $existingProdIds);
                }
            })
            ->orderBy('name')
            ->get()
            ->filter(fn($p) => in_array($p->id, $existingProdIds, true) || $eligibility->canSell($p))
            ->values();
        $uoms = Uom::where('status', 'Active')->where('is_stock_unit', true)->get();
        $companyRegistrations = CompanyGstRegistration::with('state')
            ->where(fn($q) => $q->where('status', 'Active')->when($order->company_gst_registration_id, fn($sq) => $sq->orWhere('id', $order->company_gst_registration_id)))
            ->orderByDesc('is_default')->orderBy('id')->get();
        $customerRegistrationsByParty = GstRegistrationManager::activeRegistrationsMap(CustomerGstRegistration::class, 'customer_id', $order->party_gst_registration_id);
        $states = StateMaster::dropdownOptions($order->place_of_supply_state_id, true);

        return view('sales.orders.edit', compact('order', 'customers', 'products', 'uoms', 'companyRegistrations', 'customerRegistrationsByParty', 'states'));
    }

    public function update(Request $request, SalesOrder $order)
    {
        if ($order->status !== 'Draft') {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Only Draft orders can be updated.'], 422);
            }
            return back()->with('error', 'Only Draft orders can be updated.');
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'customer_id' => 'required|exists:customers,id',
            'company_gst_registration_id' => 'nullable|exists:company_gst_registrations,id',
            'party_gst_registration_id' => 'nullable|exists:customer_gst_registrations,id',
            'place_of_supply_state_id' => 'nullable|exists:state_master,id',
            'order_date' => 'required|date',
            'delivery_date' => 'nullable|date|after_or_equal:order_date',
            'payment_terms' => 'nullable|string|max:100',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.uom_id' => 'required|exists:uoms,id',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.tax_percent' => 'nullable|numeric|min:0|max:100',
        ]);
        $validator->after(function ($v) use ($request, $order) {
            \App\Rules\UomDecimalPrecision::validateLines($v, (array) $request->input('items', []), 'items', 'quantity', 'uom_id');
            $eligibility = app(\App\Services\EligibilityService::class);
            $items = (array) $request->input('items', []);
            $existingProdIds = $order->items()->pluck('product_id')->filter()->all();
            $prods = Product::whereIn('id', collect($items)->pluck('product_id')->filter())->get()->keyBy('id');
            foreach ($items as $idx => $row) {
                $prod = isset($row['product_id']) ? $prods->get($row['product_id']) : null;
                if ($prod && !in_array($prod->id, $existingProdIds, true) && !$eligibility->canSell($prod)) {
                    $v->errors()->add("items.{$idx}.product_id", "Product '{$prod->name}' is not eligible for Sales.");
                }
            }
        });
        $validated = $validator->validate();

        $subtotal = 0;
        $taxTotal = 0;
        $lineRates = [];
        foreach ($validated['items'] as $item) {
            $lineSub = round((float) $item['quantity'] * (float) $item['unit_price'], 2);
            $taxRate = (float) ($item['tax_percent'] ?? 0);
            $lineTax = round($lineSub * ($taxRate / 100), 2);
            $subtotal += $lineSub;
            $taxTotal += $lineTax;
            $lineRates[] = ['product_id' => (int) $item['product_id'], 'tax_percent' => $taxRate, 'taxable' => $lineSub, 'tax' => $lineTax];
        }

        $customer = Customer::findOrFail($validated['customer_id']);
        try {
            $gst = $this->gstResolver->resolveForSales(
                !empty($validated['company_gst_registration_id']) ? (int) $validated['company_gst_registration_id'] : $order->company_gst_registration_id,
                $customer,
                !empty($validated['party_gst_registration_id']) ? (int) $validated['party_gst_registration_id'] : null,
                !empty($validated['place_of_supply_state_id']) ? (int) $validated['place_of_supply_state_id'] : null,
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
            $order->update([
                'customer_id' => $validated['customer_id'],
                'company_gst_registration_id' => $gst['company_gst_registration_id'],
                'party_gst_registration_id' => $gst['party_gst_registration_id'],
                'place_of_supply_state_id' => $gst['place_of_supply_state_id'],
                'tax_type' => $gst['tax_type'],
                'tax_snapshot' => $gst['snapshot'],
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'] ?? null,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'subtotal' => $subtotal,
                'taxable_amount' => $subtotal,
                'cgst_amount' => $gst['cgst_amount'],
                'sgst_amount' => $gst['sgst_amount'],
                'igst_amount' => $gst['igst_amount'],
                'total_amount' => $subtotal + $taxTotal,
            ]);

            $order->items()->delete();
            foreach ($validated['items'] as $item) {
                $product = Product::findOrFail($item['product_id']);
                $rate = (float) $item['unit_price'];
                $qty = (float) $item['quantity'];
                $lineSub = round($qty * $rate, 2);
                $taxRate = (float) ($item['tax_percent'] ?? 0);
                $lineTax = round($lineSub * ($taxRate / 100), 2);

                SalesOrderItem::create([
                    'sales_order_id' => $order->id,
                    'product_id' => $product->id,
                    'item_name' => $product->name,
                    'quantity' => $qty,
                    'dispatched_qty' => 0,
                    'uom_id' => $item['uom_id'],
                    'rate' => $rate,
                    'discount_percent' => 0,
                    'taxable_amount' => $lineSub,
                    'gst_rate' => $taxRate,
                    'gst_amount' => $lineTax,
                    'total_amount' => $lineSub + $lineTax,
                ]);
            }

            AuditService::log('sales', $order->so_number, 'update_sales_order', null, null, 'Updated sales order');
        });

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Sales Order {$order->so_number} updated.",
                'redirect' => route('sales.orders.index'),
            ]);
        }

        return redirect()->route('sales.orders.show', $order->id)->with('success', 'Sales Order updated.');
    }

    public function destroy(SalesOrder $order)
    {
        if ($order->status !== 'Draft') {
            return back()->with('error', 'Only Draft orders can be deleted.');
        }

        try {
            $num = $order->so_number;
            $order->items()->delete();
            $order->delete();

            AuditService::log('sales', $num, 'delete_sales_order', null, null, 'Deleted sales order');

            return redirect()->route('sales.orders.index')->with('success', 'Sales Order deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', 'This record is already used and cannot be deleted. You can deactivate it.');
        }
    }

    public function approve(SalesOrder $order)
    {
        if ($order->status !== 'Draft') {
            return back()->with('error', 'Only Draft orders can be confirmed.');
        }

        if (empty($order->tax_snapshot)) {
            $order->load(['customer', 'items']);
            $lineRates = $order->items->map(fn($it) => [
                'product_id' => $it->product_id,
                'tax_percent' => (float) $it->gst_rate,
                'taxable' => (float) $it->taxable_amount,
                'tax' => (float) $it->gst_amount,
            ])->all();
            $totalTax = (float) $order->cgst_amount + (float) $order->sgst_amount + (float) $order->igst_amount;
            try {
                $gst = $this->gstResolver->resolveForSales(
                    $order->company_gst_registration_id,
                    $order->customer,
                    $order->party_gst_registration_id,
                    $order->place_of_supply_state_id,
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

        $order->status = 'Confirmed';
        $order->save();

        AuditService::log('sales', $order->so_number, 'confirm_sales_order', null, null, 'Confirmed sales order');

        return redirect()->route('sales.orders.show', $order->id)->with('success', "Sales Order {$order->so_number} confirmed and released for dispatch.");
    }

    public function cancel(Request $request, SalesOrder $order)
    {
        if (in_array($order->status, ['Fully Dispatched', 'Invoiced', 'Cancelled'])) {
            return back()->with('error', 'Fulfilled, invoiced, or already cancelled orders cannot be cancelled.');
        }

        $request->validate(['reason' => 'required|string|max:500']);

        $order->status = 'Cancelled';
        $order->save();

        AuditService::log('sales', $order->so_number, 'cancel_sales_order', null, ['reason' => $request->input('reason')], 'Cancelled sales order');

        return redirect()->route('sales.orders.show', $order->id)->with('success', 'Sales Order cancelled.');
    }
}
