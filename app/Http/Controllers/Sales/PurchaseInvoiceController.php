<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\CompanyGstRegistration;
use App\Models\Grn;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierGstRegistration;
use App\Services\AuditService;
use App\Services\DocumentNumberService;
use App\Services\GstRegistrationManager;
use App\Services\GstTaxTypeResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PurchaseInvoiceController extends Controller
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
        $query = PurchaseInvoice::with(['supplier', 'grn', 'purchaseOrder']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('internal_invoice_number', 'like', "%{$search}%")
                  ->orWhere('supplier_invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('supplier', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($status = $request->input('status')) {
            $query->where('payment_status', $status);
        }

        $invoices = $query->latest()->paginate(10)->withQueryString();

        return view('sales.purchase-invoices.index', compact('invoices'));
    }

    public function create()
    {
        $suppliers = Supplier::where('status', 'Active')->orderBy('name')->get();
        $grns = Grn::where('status', 'Completed')->with(['supplier', 'purchaseOrder'])->latest()->get();
        $orders = PurchaseOrder::where('status', 'Approved')->with('supplier')->latest()->get();
        $companyRegistrations = CompanyGstRegistration::with('state')->where('status', 'Active')->orderByDesc('is_default')->orderBy('id')->get();
        $supplierRegistrationsByParty = GstRegistrationManager::activeRegistrationsMap(SupplierGstRegistration::class, 'supplier_id');

        return view('sales.purchase-invoices.create', compact('suppliers', 'grns', 'orders', 'companyRegistrations', 'supplierRegistrationsByParty'));
    }

    public function store(Request $request)
    {
        if (!$request->filled('supplier_invoice_number') && $request->filled('invoice_number')) {
            $request->merge(['supplier_invoice_number' => $request->input('invoice_number')]);
        }
        if (!$request->filled('invoice_date') && $request->filled('bill_date')) {
            $request->merge(['invoice_date' => $request->input('bill_date')]);
        }
        if (!$request->filled('taxable_amount') && $request->filled('subtotal')) {
            $request->merge(['taxable_amount' => $request->input('subtotal')]);
        }
        if (!$request->filled('total_amount') && $request->filled('grand_total')) {
            $request->merge(['total_amount' => $request->input('grand_total')]);
        }

        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'company_gst_registration_id' => 'nullable|exists:company_gst_registrations,id',
            'party_gst_registration_id' => 'nullable|exists:supplier_gst_registrations,id',
            'supplier_invoice_number' => 'required|string|max:50',
            'grn_id' => 'nullable|exists:grns,id',
            'purchase_order_id' => 'nullable|exists:purchase_orders,id',
            'invoice_date' => 'required|date',
            'taxable_amount' => 'required|numeric|min:0',
            'other_charges' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0.01|gte:taxable_amount',
        ]);

        $grn = !empty($validated['grn_id']) ? Grn::with('purchaseOrder')->find($validated['grn_id']) : null;
        $poId = $validated['purchase_order_id'] ?? $grn?->purchase_order_id;
        $linkedPo = $poId ? PurchaseOrder::find($poId) : null;

        $taxable = (float) $validated['taxable_amount'];
        $otherCharges = (float) ($validated['other_charges'] ?? 0);
        $totalAmount = (float) $validated['total_amount'];
        $taxDiff = max(0, round($totalAmount - $taxable - $otherCharges, 2));

        $supplier = Supplier::findOrFail($validated['supplier_id']);
        try {
            $gst = $this->gstResolver->resolveForPurchase(
                !empty($validated['company_gst_registration_id']) ? (int) $validated['company_gst_registration_id'] : $linkedPo?->company_gst_registration_id,
                $supplier,
                !empty($validated['party_gst_registration_id']) ? (int) $validated['party_gst_registration_id'] : $linkedPo?->party_gst_registration_id,
                $taxable,
                $taxDiff,
                []
            );
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'errors' => ['_general' => [$e->getMessage()]]], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }

        $internalNumber = $this->docService->generate('PURCHASE_INV');

        $invoice = PurchaseInvoice::create([
            'internal_invoice_number' => $internalNumber,
            'supplier_invoice_number' => $validated['supplier_invoice_number'],
            'supplier_id' => $validated['supplier_id'],
            'company_gst_registration_id' => $gst['company_gst_registration_id'],
            'party_gst_registration_id' => $gst['party_gst_registration_id'],
            'place_of_supply_state_id' => $gst['place_of_supply_state_id'],
            'tax_type' => $gst['tax_type'],
            'tax_snapshot' => $gst['snapshot'],
            'grn_id' => $validated['grn_id'] ?? null,
            'purchase_order_id' => $poId,
            'invoice_date' => $validated['invoice_date'],
            'taxable_amount' => $taxable,
            'discount_amount' => 0,
            'cgst_amount' => $gst['cgst_amount'],
            'sgst_amount' => $gst['sgst_amount'],
            'igst_amount' => $gst['igst_amount'],
            'other_charges' => $otherCharges,
            'total_amount' => $totalAmount,
            'paid_amount' => 0,
            'balance_amount' => $totalAmount,
            'payment_status' => 'Unpaid',
            'created_by' => Auth::id(),
        ]);

        AuditService::log('accounts', $invoice->internal_invoice_number, 'create_purchase_invoice', null, $invoice->toArray(), 'Recorded vendor purchase invoice');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Purchase Invoice {$invoice->internal_invoice_number} booked.",
                'redirect' => route('sales.purchase-invoices.index'),
            ]);
        }

        return redirect()->route('sales.purchase-invoices.index')
            ->with('success', "Purchase Invoice {$invoice->internal_invoice_number} booked.");
    }

    public function show(PurchaseInvoice $purchaseInvoice)
    {
        $purchaseInvoice->load(['supplier', 'grn', 'purchaseOrder', 'payments']);
        return view('sales.purchase-invoices.show', compact('purchaseInvoice'));
    }

    public function edit($id = null)
    {
        return redirect()->back();
    }
}
