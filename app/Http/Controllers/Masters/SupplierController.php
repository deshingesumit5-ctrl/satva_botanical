<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\StoreSupplierRequest;
use App\Http\Requests\Masters\UpdateSupplierRequest;
use App\Models\AuditTrail;
use App\Models\Material;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\StateMaster;
use App\Models\Supplier;
use App\Models\SupplierAddress;
use App\Models\SupplierApprovalHistory;
use App\Models\SupplierBankDetail;
use App\Models\SupplierCommercialTerm;
use App\Models\SupplierDocument;
use App\Models\SupplierGstRegistration;
use App\Models\SupplierItem;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\GstRegistrationManager;
use App\Support\MediaStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = Supplier::with(['stateMaster', 'defaultGstRegistration', 'activeCommercialTerm', 'items.material', 'items.product']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('display_name', "%{$search}%")
                    ->orWhereLike('code', "%{$search}%")
                    ->orWhereLike('contact_person', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('mobile', "%{$search}%")
                    ->orWhereLike('pan', "%{$search}%")
                    ->orWhereLike('state', "%{$search}%")
                    ->orWhereLike('city', "%{$search}%")
                    ->orWhereLike('gstin', "%{$search}%")
                    ->orWhereHas('stateMaster', fn($sq) => $sq->whereLike('state_name', "%{$search}%")->orWhereLike('gst_state_code', "%{$search}%"))
                    ->orWhereHas('gstRegistrations', fn($gq) => $gq->whereLike('gstin', "%{$search}%"));
            });
        }

        if ($supplierType = $request->input('supplier_type')) {
            $query->where('supplier_type', $supplierType);
        }

        if ($businessType = $request->input('business_type')) {
            $query->where('business_type', $businessType);
        }

        if ($stateId = $request->input('state_id')) {
            $query->where('state_id', $stateId);
        }

        if ($city = trim((string) $request->input('city'))) {
            $query->whereLike('city', "%{$city}%");
        }

        if ($request->filled('gst_registered') && $request->input('gst_registered') !== '') {
            $query->where('gst_registered', $request->input('gst_registered') === '1');
        }

        if ($status = $request->input('status')) {
            if (in_array($status, ['Draft', 'Pending Approval', 'Blocked'], true)) {
                $query->where('supplier_status', $status);
            } else {
                $query->where(function ($q) use ($status) {
                    $q->where('supplier_status', $status)
                      ->orWhere(function ($sub) use ($status) {
                          $sub->where(fn ($n) => $n->whereNull('supplier_status')->orWhere('supplier_status', ''))
                              ->where('status', $status);
                      });
                });
            }
        }

        if ($from = $request->input('created_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('created_to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        $sortBy = in_array($request->input('sort_by'), ['code', 'name', 'supplier_type', 'created_at', 'supplier_status'], true)
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $perPage = (int) $request->input('per_page', 10);
        $suppliers = $query->orderBy($sortBy, $sortDir)->paginate($perPage)->withQueryString();

        $isFragment = $request->header('X-Sattva-Master-Fragment') === '1';
        $states = $isFragment ? collect() : StateMaster::dropdownOptions(null, false);
        $supplierTypes = $isFragment ? [] : SystemSetting::supplierTypes();
        $businessTypes = $isFragment ? [] : SystemSetting::businessTypes();

        return view('masters.suppliers.index', compact('suppliers', 'states', 'supplierTypes', 'businessTypes'));
    }

    public function create()
    {
        $states = StateMaster::dropdownOptions(null, true);
        $eligibility = app(\App\Services\EligibilityService::class);
        $materials = Material::with('category')->where('status', 'Active')->orderBy('name')->get()
            ->filter(fn($m) => $eligibility->canPurchase($m))
            ->values();
        $products = Product::where('status', 'Active')->orderBy('name')->get();
        $supplierTypes = SystemSetting::supplierTypes();
        $businessTypes = SystemSetting::businessTypes();
        $paymentTermsOptions = SystemSetting::paymentTermsOptions();
        $allowManualCode = (bool) SystemSetting::getVal('allow_manual_supplier_code', true);
        $approvalEnabled = (bool) SystemSetting::getVal('enable_supplier_approval_workflow', false);
        $nextCode = $this->generateNextSupplierCode();

        return view('masters.suppliers.create', compact(
            'states',
            'materials',
            'products',
            'supplierTypes',
            'businessTypes',
            'paymentTermsOptions',
            'allowManualCode',
            'approvalEnabled',
            'nextCode'
        ));
    }

    public function store(StoreSupplierRequest $request)
    {
        $validated = $request->validated();
        $selectedItems = $validated['products'] ?? [];
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : !empty($validated['gstin']);
        $legacyGstin = $validated['gstin'] ?? null;

        $registeredAddr = $request->input('registered_address');
        $commAddr = $request->input('communication_address');
        $additionalAddrs = $request->input('additional_addresses', []);
        $bankAccounts = $request->input('bank_accounts');
        $commercialTerms = $request->input('commercial_terms');
        $submitAction = $request->input('workflow_action'); // save_draft, submit_approval, or null

        unset(
            $validated['products'],
            $validated['gst_registrations'],
            $validated['registered_address'],
            $validated['communication_address'],
            $validated['additional_addresses'],
            $validated['bank_accounts'],
            $validated['commercial_terms']
        );

        if (!empty($validated['state_id']) && empty($validated['state'])) {
            $validated['state'] = StateMaster::where('id', $validated['state_id'])->value('state_name');
        }
        $validated['gst_registered'] = $gstRegistered;

        $allowManual = (bool) SystemSetting::getVal('allow_manual_supplier_code', true);
        if (!$allowManual || empty($validated['code'])) {
            $validated['code'] = $this->generateNextSupplierCode();
        }

        $validated['opening_balance'] = isset($validated['opening_balance']) && $validated['opening_balance'] !== ''
            ? round((float) $validated['opening_balance'], 2)
            : 0.00;

        $approvalEnabled = (bool) SystemSetting::getVal('enable_supplier_approval_workflow', false);
        $requestedSupplierStatus = $validated['supplier_status'] ?? $validated['status'];
        if ($submitAction === 'save_draft') {
            $requestedSupplierStatus = 'Draft';
        } elseif ($submitAction === 'submit_approval') {
            $requestedSupplierStatus = 'Pending Approval';
        } elseif ($approvalEnabled && $requestedSupplierStatus === 'Active') {
            // When approval workflow is enabled, new suppliers start as Draft or Pending Approval unless approved
            $requestedSupplierStatus = 'Pending Approval';
        }

        $validated['supplier_status'] = $requestedSupplierStatus;
        $validated['status'] = $requestedSupplierStatus === 'Active' ? 'Active' : 'Inactive';
        $validated['created_by'] = Auth::id();
        $validated['updated_by'] = Auth::id();

        if (is_array($commercialTerms) && !empty($commercialTerms['payment_terms'])) {
            $validated['payment_terms'] = $commercialTerms['payment_terms'];
        }

        $certUploads = $this->storeGstCertificates($request);

        $supplier = DB::transaction(function () use ($validated, $selectedItems, $regRows, $gstRegistered, $legacyGstin, $certUploads, $registeredAddr, $commAddr, $additionalAddrs, $bankAccounts, $commercialTerms, $request) {
            $supplier = Supplier::create($validated);
            $this->syncSupplierItems($supplier, $selectedItems);
            $this->syncSupplierAddresses($supplier, $registeredAddr, $commAddr, $additionalAddrs);
            $this->syncSupplierBankDetails($supplier, $bankAccounts);
            $this->syncSupplierCommercialTerms($supplier, $commercialTerms);
            $this->storeInitialDocuments($request, $supplier);

            GstRegistrationManager::sync(
                $supplier,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $supplier->state_id,
                $supplier->address,
                $certUploads
            );

            if (in_array($supplier->supplier_status, ['Pending Approval', 'Active'], true)) {
                SupplierApprovalHistory::create([
                    'supplier_id' => $supplier->id,
                    'action' => $supplier->supplier_status === 'Pending Approval' ? 'Submitted' : 'Activated',
                    'action_by' => Auth::id(),
                    'action_at' => now(),
                    'remarks' => 'Initial supplier creation',
                ]);
            }

            AuditService::log('masters', $supplier->code, 'create', null, $supplier->load(['items', 'gstRegistrations', 'addresses', 'commercialTerms'])->toArray(), 'Created supplier');
            return $supplier;
        });

        $msg = "Supplier '{$supplier->name}' ({$supplier->code}) saved with status '{$supplier->supplier_status}'.";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.suppliers.index'),
            ]);
        }

        return redirect()->route('masters.suppliers.index')->with('success', $msg);
    }

    public function show(Supplier $supplier)
    {
        $supplier->load([
            'stateMaster',
            'gstRegistrations.state',
            'gstRegistrations.verifiedByUser',
            'addresses.state',
            'bankDetails.verifiedByUser',
            'commercialTerms',
            'documents.uploadedByUser',
            'approvalHistories.actionByUser',
            'items.material',
            'items.product',
            'createdByUser',
            'updatedByUser',
        ]);

        // Live Purchase History & Supplier Ledger Summary (derived from transaction tables)
        $purchaseOrders = PurchaseOrder::where('supplier_id', $supplier->id)->latest('po_date')->get();
        $grns = $supplier->grns()->latest('receipt_date')->get();
        $invoices = PurchaseInvoice::where('supplier_id', $supplier->id)->latest('invoice_date')->get();
        $payments = SupplierPayment::where('supplier_id', $supplier->id)->latest('payment_date')->get();

        $totalGrnQty = DB::table('grn_items')
            ->join('grns', 'grns.id', '=', 'grn_items.grn_id')
            ->where('grns.supplier_id', $supplier->id)
            ->sum('grn_items.received_qty');

        $purchaseSummary = [
            'total_pos' => $purchaseOrders->count(),
            'open_pos' => $purchaseOrders->whereIn('status', ['Draft', 'Approved', 'Partially Received'])->count(),
            'total_grn_qty' => (float) $totalGrnQty,
            'total_po_value' => (float) $purchaseOrders->sum('total_amount'),
            'total_invoice_val' => (float) $invoices->sum('total_amount'),
            'last_purchase_date' => $purchaseOrders->first()?->po_date?->format('d-m-Y') ?? ($grns->first()?->receipt_date?->format('d-m-Y') ?? '-'),
        ];

        $totalInvoiced = (float) $invoices->sum('total_amount');
        $totalPaid = (float) $payments->sum('amount');
        $openingBal = (float) ($supplier->opening_balance ?? 0);
        $outstandingPayable = max(0, round($openingBal + $totalInvoiced - $totalPaid, 2));

        $ledgerSummary = [
            'opening_balance' => $openingBal,
            'total_debit' => $totalPaid,
            'total_credit' => $totalInvoiced,
            'outstanding_payable' => $outstandingPayable,
            'last_payment_date' => $payments->first()?->payment_date?->format('d-m-Y') ?? '-',
        ];

        $auditLogs = AuditTrail::where('module', 'masters')
            ->where('record_reference', $supplier->code)
            ->latest('id')
            ->limit(50)
            ->get();

        $canViewUnmaskedBank = Auth::user()?->hasPermission('masters.suppliers.edit') || Auth::user()?->isSuperAdmin();

        return view('masters.suppliers.show', compact(
            'supplier',
            'purchaseOrders',
            'grns',
            'invoices',
            'payments',
            'purchaseSummary',
            'ledgerSummary',
            'auditLogs',
            'canViewUnmaskedBank'
        ));
    }

    public function edit(Supplier $supplier)
    {
        $supplier->load(['items', 'stateMaster', 'gstRegistrations.state', 'addresses.state', 'bankDetails', 'commercialTerms', 'documents']);
        $states = StateMaster::dropdownOptions($supplier->state_id, true);
        $eligibility = app(\App\Services\EligibilityService::class);
        $existingMaterialIds = $supplier->items->pluck('material_id')->filter()->all();
        $materials = Material::with('category')->where('status', 'Active')->orderBy('name')->get()
            ->filter(fn($m) => in_array($m->id, $existingMaterialIds, true) || $eligibility->canPurchase($m))
            ->values();
        $products = Product::where('status', 'Active')->orderBy('name')->get();
        $supplierTypes = SystemSetting::supplierTypes();
        $businessTypes = SystemSetting::businessTypes();
        $paymentTermsOptions = SystemSetting::paymentTermsOptions();
        $approvalEnabled = (bool) SystemSetting::getVal('enable_supplier_approval_workflow', false);

        return view('masters.suppliers.edit', compact(
            'supplier',
            'states',
            'materials',
            'products',
            'supplierTypes',
            'businessTypes',
            'paymentTermsOptions',
            'approvalEnabled'
        ));
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier)
    {
        $validated = $request->validated();
        $hasProducts = array_key_exists('products', $validated) || $request->boolean('has_supplier_form');
        $selectedItems = $validated['products'] ?? [];
        $regRows = $request->has('gst_registrations') ? (array) $request->input('gst_registrations', []) : null;
        $gstRegistered = $request->has('gst_registered') ? $request->boolean('gst_registered') : (bool) $supplier->gst_registered;
        $legacyGstin = $validated['gstin'] ?? null;

        $registeredAddr = $request->input('registered_address');
        $commAddr = $request->input('communication_address');
        $additionalAddrs = $request->input('additional_addresses');
        $bankAccounts = $request->input('bank_accounts');
        $commercialTerms = $request->input('commercial_terms');
        $submitAction = $request->input('workflow_action');

        unset(
            $validated['products'],
            $validated['gst_registrations'],
            $validated['registered_address'],
            $validated['communication_address'],
            $validated['additional_addresses'],
            $validated['bank_accounts'],
            $validated['commercial_terms']
        );

        if (!empty($validated['state_id']) && empty($validated['state'])) {
            $validated['state'] = StateMaster::where('id', $validated['state_id'])->value('state_name');
        }

        if (array_key_exists('opening_balance', $validated)) {
            $validated['opening_balance'] = $validated['opening_balance'] !== null && $validated['opening_balance'] !== ''
                ? round((float) $validated['opening_balance'], 2)
                : 0.00;
        }

        $approvalEnabled = (bool) SystemSetting::getVal('enable_supplier_approval_workflow', false);
        $requestedSupplierStatus = $validated['supplier_status'] ?? $validated['status'];
        if ($submitAction === 'submit_approval') {
            $requestedSupplierStatus = 'Pending Approval';
        } elseif ($approvalEnabled && $requestedSupplierStatus === 'Active' && $supplier->supplier_status !== 'Active') {
            $requestedSupplierStatus = 'Pending Approval';
        }
        $validated['supplier_status'] = $requestedSupplierStatus;
        $validated['status'] = $requestedSupplierStatus === 'Active' ? 'Active' : 'Inactive';
        $validated['updated_by'] = Auth::id();

        if (is_array($commercialTerms) && !empty($commercialTerms['payment_terms'])) {
            $validated['payment_terms'] = $commercialTerms['payment_terms'];
        }

        $certUploads = $this->storeGstCertificates($request);

        DB::transaction(function () use ($supplier, $validated, $selectedItems, $hasProducts, $regRows, $gstRegistered, $legacyGstin, $certUploads, $registeredAddr, $commAddr, $additionalAddrs, $bankAccounts, $commercialTerms, $submitAction, $request) {
            $old = $supplier->load(['items', 'gstRegistrations', 'addresses', 'bankDetails', 'commercialTerms'])->toArray();
            $supplier->update($validated);
            if ($hasProducts) {
                $this->syncSupplierItems($supplier, $selectedItems);
            }
            if ($registeredAddr !== null || $commAddr !== null || $additionalAddrs !== null || $request->boolean('has_supplier_form')) {
                $this->syncSupplierAddresses($supplier, $registeredAddr, $commAddr, $additionalAddrs ?? []);
            }
            if ($bankAccounts !== null) {
                $this->syncSupplierBankDetails($supplier, $bankAccounts);
            }
            if ($commercialTerms !== null) {
                $this->syncSupplierCommercialTerms($supplier, $commercialTerms);
            }
            $this->storeInitialDocuments($request, $supplier);

            GstRegistrationManager::sync(
                $supplier,
                'gstRegistrations',
                $regRows,
                $gstRegistered,
                $legacyGstin,
                $supplier->state_id,
                $supplier->address,
                $certUploads
            );

            if ($submitAction === 'submit_approval') {
                SupplierApprovalHistory::create([
                    'supplier_id' => $supplier->id,
                    'action' => 'Submitted',
                    'action_by' => Auth::id(),
                    'action_at' => now(),
                    'remarks' => 'Submitted supplier for approval',
                ]);
            }

            AuditService::log('masters', $supplier->code, 'update', $old, $supplier->fresh(['items', 'gstRegistrations', 'addresses', 'commercialTerms'])->toArray(), 'Updated supplier');
        });

        $msg = "Supplier '{$supplier->name}' updated successfully.";
        if ($request->expectsJson()) {
            return response()->json([
                'success'  => true,
                'message'  => $msg,
                'redirect' => route('masters.suppliers.index'),
            ]);
        }

        return redirect()->route('masters.suppliers.index')->with('success', $msg);
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchaseOrders()->exists() || $supplier->grns()->exists() || $supplier->purchaseInvoices()->exists()) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }

        try {
            $old = $supplier->toArray();
            $supplier->delete();
            AuditService::log('masters', $supplier->code, 'delete', $old, null, 'Deleted supplier');

            return redirect()->route('masters.suppliers.index')->with('success', "Supplier deleted successfully.");
        } catch (\Illuminate\Database\QueryException $e) {
            return back()->with('error', "This record is already used and cannot be deleted. You can deactivate it.");
        }
    }

    public function toggleStatus(Supplier $supplier)
    {
        $old = $supplier->effective_status;
        $newStatus = ($old === 'Active') ? 'Inactive' : 'Active';

        if ($newStatus === 'Active' && SystemSetting::getVal('enable_supplier_approval_workflow', false) && $old === 'Draft') {
            return back()->with('warning', 'Approval workflow is enabled. Please submit and approve this supplier before activating.');
        }

        $pendingPos = $supplier->purchaseOrders()->whereIn('status', ['Draft', 'Approved', 'Partially Received'])->count();
        $supplier->status = $newStatus;
        $supplier->supplier_status = $newStatus;
        $supplier->updated_by = Auth::id();
        $supplier->save();

        SupplierApprovalHistory::create([
            'supplier_id' => $supplier->id,
            'action' => $newStatus === 'Active' ? 'Activated' : 'Deactivated',
            'action_by' => Auth::id(),
            'action_at' => now(),
            'remarks' => $pendingPos > 0 && $newStatus === 'Inactive' ? "Deactivated with {$pendingPos} open PO(s)" : null,
        ]);

        AuditService::log('masters', $supplier->code, 'status_change', ['status' => $old], ['status' => $newStatus], 'Toggled supplier status');

        $msg = "Supplier '{$supplier->name}' status updated to {$newStatus}.";
        if ($pendingPos > 0 && $newStatus === 'Inactive') {
            $msg .= " Note: {$pendingPos} pending Purchase Order(s) remain accessible.";
        }

        return redirect()->back()->with('success', $msg);
    }

    public function submit(Supplier $supplier)
    {
        $supplier->update([
            'supplier_status' => 'Pending Approval',
            'status' => 'Inactive',
            'updated_by' => Auth::id(),
        ]);

        SupplierApprovalHistory::create([
            'supplier_id' => $supplier->id,
            'action' => 'Submitted',
            'action_by' => Auth::id(),
            'action_at' => now(),
            'remarks' => 'Submitted for approval',
        ]);

        AuditService::log('masters', $supplier->code, 'submit_supplier', null, ['supplier_status' => 'Pending Approval'], 'Submitted supplier for approval');

        return back()->with('success', "Supplier '{$supplier->name}' submitted for approval.");
    }

    public function approve(Request $request, Supplier $supplier)
    {
        if (SystemSetting::getVal('enable_supplier_maker_checker', false) && $supplier->created_by === Auth::id() && !Auth::user()->isSuperAdmin()) {
            return back()->with('error', 'Maker-checker control: the user who created this supplier cannot approve it.');
        }

        $supplier->update([
            'supplier_status' => 'Active',
            'status' => 'Active',
            'updated_by' => Auth::id(),
        ]);

        SupplierApprovalHistory::create([
            'supplier_id' => $supplier->id,
            'action' => 'Approved',
            'action_by' => Auth::id(),
            'action_at' => now(),
            'remarks' => $request->input('remarks', 'Approved supplier'),
        ]);

        AuditService::log('masters', $supplier->code, 'approve_supplier', null, ['supplier_status' => 'Active'], $request->input('remarks', 'Approved supplier'));

        return back()->with('success', "Supplier '{$supplier->name}' approved and activated.");
    }

    public function reject(Request $request, Supplier $supplier)
    {
        $request->validate(['remarks' => 'required|string|max:500']);

        $supplier->update([
            'supplier_status' => 'Draft',
            'status' => 'Inactive',
            'updated_by' => Auth::id(),
        ]);

        SupplierApprovalHistory::create([
            'supplier_id' => $supplier->id,
            'action' => 'Rejected',
            'action_by' => Auth::id(),
            'action_at' => now(),
            'remarks' => $request->input('remarks'),
        ]);

        AuditService::log('masters', $supplier->code, 'reject_supplier', null, ['supplier_status' => 'Draft'], $request->input('remarks'));

        return back()->with('success', "Supplier '{$supplier->name}' returned to Draft with rejection reason.");
    }

    public function block(Request $request, Supplier $supplier)
    {
        $request->validate(['remarks' => 'nullable|string|max:500']);

        $old = $supplier->effective_status;
        $supplier->update([
            'supplier_status' => 'Blocked',
            'status' => 'Inactive',
            'updated_by' => Auth::id(),
        ]);

        SupplierApprovalHistory::create([
            'supplier_id' => $supplier->id,
            'action' => 'Blocked',
            'action_by' => Auth::id(),
            'action_at' => now(),
            'remarks' => $request->input('remarks', 'Blocked supplier'),
        ]);

        AuditService::log('masters', $supplier->code, 'block_supplier', ['supplier_status' => $old], ['supplier_status' => 'Blocked'], $request->input('remarks', 'Blocked supplier'));

        return back()->with('success', "Supplier '{$supplier->name}' has been blocked from new purchase transactions.");
    }

    public function verifyBank(Supplier $supplier, SupplierBankDetail $bankDetail)
    {
        if ($bankDetail->supplier_id !== $supplier->id) {
            abort(404);
        }
        $bankDetail->update([
            'verification_status' => 'Verified',
            'verified_by' => Auth::id(),
            'verified_at' => now(),
        ]);
        AuditService::log('masters', $supplier->code, 'verify_supplier_bank', null, ['bank_detail_id' => $bankDetail->id], "Verified bank account ending {$bankDetail->account_number_last4}");

        return back()->with('success', 'Supplier bank account marked as Verified.');
    }

    public function verifyGst(Request $request, Supplier $supplier, SupplierGstRegistration $gstRegistration)
    {
        if ($gstRegistration->supplier_id !== $supplier->id) {
            abort(404);
        }
        $gstRegistration->update([
            'verification_status' => 'Verified',
            'verified_by'         => Auth::id(),
            'verified_at'         => now(),
            'updated_by'          => Auth::id(),
        ]);
        AuditService::log('masters', $supplier->code, 'verify_supplier_gst', null, ['gst_registration_id' => $gstRegistration->id], "Verified GSTIN {$gstRegistration->gstin}");

        $msg = 'Supplier GST registration marked as Verified.';
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function uploadDocument(Request $request, Supplier $supplier)
    {
        $maxKb = ((int) SystemSetting::getVal('attachment_size_limit_mb', 10)) * 1024;
        $validated = $request->validate([
            'document_type' => 'required|string|max:80',
            'document_number' => 'nullable|string|max:100',
            'expiry_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:500',
            'file' => "required|file|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:{$maxKb}",
        ]);

        $file = $request->file('file');
        $path = MediaStorage::store($file, "suppliers/{$supplier->id}/documents");

        $prevVersion = (int) SupplierDocument::where('supplier_id', $supplier->id)
            ->where('document_type', $validated['document_type'])
            ->max('version');

        // Mark previous active versions of same type Inactive (traceable version history)
        SupplierDocument::where('supplier_id', $supplier->id)
            ->where('document_type', $validated['document_type'])
            ->where('status', 'Active')
            ->update(['status' => 'Inactive']);

        $doc = SupplierDocument::create([
            'supplier_id' => $supplier->id,
            'document_type' => $validated['document_type'],
            'document_number' => $validated['document_number'] ?? null,
            'document_name' => $file->getClientOriginalName(),
            'file_reference' => $path,
            'version' => $prevVersion + 1,
            'uploaded_by' => Auth::id(),
            'uploaded_at' => now(),
            'expiry_date' => $validated['expiry_date'] ?? null,
            'verification_status' => 'Pending',
            'remarks' => $validated['remarks'] ?? null,
            'status' => 'Active',
        ]);

        AuditService::log('masters', $supplier->code, 'upload_document', null, ['document_type' => $doc->document_type, 'version' => $doc->version], "Uploaded {$doc->document_type} v{$doc->version}");

        return back()->with('success', "{$doc->document_type} (v{$doc->version}) uploaded successfully.");
    }

    public function downloadDocument(Supplier $supplier, SupplierDocument $document)
    {
        if ($document->supplier_id !== $supplier->id || !MediaStorage::exists($document->file_reference)) {
            abort(404);
        }
        return MediaStorage::download($document->file_reference, $document->document_name);
    }

    public function checkDuplicates(Request $request)
    {
        $ignoreId = $request->integer('ignore_id');
        $warnings = [];

        if ($name = trim((string) $request->input('name'))) {
            $matches = Supplier::whereLike('name', "%{$name}%")
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->limit(5)->get(['id', 'code', 'name']);
            if ($matches->isNotEmpty()) {
                $warnings[] = 'Similar Supplier Name(s): ' . $matches->map(fn($s) => "{$s->name} ({$s->code})")->implode(', ');
            }
        }

        if ($pan = strtoupper(trim((string) $request->input('pan')))) {
            $matches = Supplier::where('pan', $pan)
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->get(['id', 'code', 'name']);
            if ($matches->isNotEmpty()) {
                $warnings[] = "PAN '{$pan}' is already recorded on: " . $matches->map(fn($s) => "{$s->name} ({$s->code})")->implode(', ');
            }
        }

        if ($mobile = trim((string) $request->input('mobile'))) {
            $matches = Supplier::where('mobile', $mobile)
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->get(['id', 'code', 'name']);
            if ($matches->isNotEmpty()) {
                $warnings[] = "Mobile '{$mobile}' matches: " . $matches->map(fn($s) => "{$s->name} ({$s->code})")->implode(', ');
            }
        }

        if ($email = trim((string) $request->input('email'))) {
            $matches = Supplier::where('email', $email)
                ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
                ->get(['id', 'code', 'name']);
            if ($matches->isNotEmpty()) {
                $warnings[] = "Email '{$email}' matches: " . $matches->map(fn($s) => "{$s->name} ({$s->code})")->implode(', ');
            }
        }

        return response()->json(['warnings' => $warnings]);
    }

    public function commercialDefaults(Supplier $supplier)
    {
        $term = $supplier->activeCommercialTerm;
        $totalInvoiced = (float) PurchaseInvoice::where('supplier_id', $supplier->id)->sum('total_amount');
        $totalPaid = (float) SupplierPayment::where('supplier_id', $supplier->id)->sum('amount');
        $outstanding = max(0, round(((float) ($supplier->opening_balance ?? 0)) + $totalInvoiced - $totalPaid, 2));

        return response()->json([
            'payment_terms' => $term?->payment_terms ?? ($supplier->payment_terms ?: '30 Days Credit'),
            'credit_period_days' => $term?->credit_period_days ?? 30,
            'credit_limit' => $term?->credit_limit !== null ? (float) $term->credit_limit : null,
            'standard_lead_time_days' => $term?->standard_lead_time_days,
            'delivery_terms' => $term?->delivery_terms,
            'outstanding_payable' => $outstanding,
        ]);
    }

    public function export(Request $request)
    {
        $suppliers = Supplier::with(['stateMaster', 'activeCommercialTerm'])->orderBy('code')->get();
        return response()->streamDownload(function () use ($suppliers) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Supplier Code', 'Supplier Name', 'Type', 'Business Type', 'PAN', 'Primary Contact', 'Mobile', 'GST Registered', 'Primary GSTIN', 'State', 'Payment Terms', 'Status']);
            foreach ($suppliers as $s) {
                fputcsv($out, [
                    $s->code,
                    $s->name,
                    $s->supplier_type ?? '-',
                    $s->business_type ?? '-',
                    $s->pan ?? '-',
                    $s->contact_person ?? '-',
                    $s->mobile ?? '-',
                    $s->gst_registered ? 'Registered' : 'Unregistered',
                    $s->gstin ?? '-',
                    $s->stateMaster?->display_label ?? ($s->state ?: '-'),
                    $s->activeCommercialTerm?->payment_terms ?? ($s->payment_terms ?? '-'),
                    $s->effective_status,
                ]);
            }
            fclose($out);
        }, 'suppliers_' . now()->format('Ymd_His') . '.csv', ['Content-Type' => 'text/csv']);
    }

    protected function syncSupplierItems(Supplier $supplier, array $selectedKeys): void
    {
        SupplierItem::where('supplier_id', $supplier->id)->delete();

        $seen = [];
        foreach ($selectedKeys as $key) {
            if (!preg_match('/^(material|product):(\d+)$/', (string) $key, $m)) {
                continue;
            }
            $canonical = "{$m[1]}:{$m[2]}";
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;

            SupplierItem::create([
                'supplier_id' => $supplier->id,
                'item_type' => $m[1],
                'material_id' => $m[1] === 'material' ? (int) $m[2] : null,
                'product_id' => $m[1] === 'product' ? (int) $m[2] : null,
            ]);
        }
    }

    protected function syncSupplierAddresses(Supplier $supplier, ?array $reg, ?array $comm, array $additional): void
    {
        $stateCodes = StateMaster::pluck('gst_state_code', 'id');

        // Always keep a Registered address synced
        $regLine1 = trim((string) ($reg['address_line_1'] ?? $supplier->address ?? ''));
        $regStateId = !empty($reg['state_id']) ? (int) $reg['state_id'] : $supplier->state_id;
        if ($regLine1 !== '' || $regStateId) {
            SupplierAddress::updateOrCreate(
                ['supplier_id' => $supplier->id, 'address_type' => 'Registered'],
                [
                    'same_as_registered' => false,
                    'address_line_1' => $regLine1 !== '' ? $regLine1 : null,
                    'address_line_2' => $reg['address_line_2'] ?? null,
                    'landmark' => $reg['landmark'] ?? $supplier->landmark,
                    'locality' => $reg['locality'] ?? null,
                    'city' => $reg['city'] ?? $supplier->city,
                    'district' => $reg['district'] ?? null,
                    'state_id' => $regStateId,
                    'state_code' => $regStateId ? ($stateCodes[$regStateId] ?? null) : null,
                    'pincode' => $reg['pincode'] ?? $supplier->pincode,
                    'country' => $reg['country'] ?? 'India',
                    'remarks' => $reg['remarks'] ?? null,
                    'is_default' => true,
                    'status' => 'Active',
                ]
            );
        }

        if (is_array($comm)) {
            $sameAsReg = filter_var($comm['same_as_registered'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($sameAsReg) {
                SupplierAddress::updateOrCreate(
                    ['supplier_id' => $supplier->id, 'address_type' => 'Communication'],
                    [
                        'same_as_registered' => true,
                        'address_line_1' => $regLine1 !== '' ? $regLine1 : null,
                        'address_line_2' => $reg['address_line_2'] ?? null,
                        'landmark' => $reg['landmark'] ?? $supplier->landmark,
                        'locality' => $reg['locality'] ?? null,
                        'city' => $reg['city'] ?? $supplier->city,
                        'district' => $reg['district'] ?? null,
                        'state_id' => $regStateId,
                        'state_code' => $regStateId ? ($stateCodes[$regStateId] ?? null) : null,
                        'pincode' => $reg['pincode'] ?? $supplier->pincode,
                        'country' => $reg['country'] ?? 'India',
                        'remarks' => $comm['remarks'] ?? null,
                        'is_default' => false,
                        'status' => 'Active',
                    ]
                );
            } elseif (!empty(trim((string) ($comm['address_line_1'] ?? '')))) {
                $commStateId = !empty($comm['state_id']) ? (int) $comm['state_id'] : null;
                SupplierAddress::updateOrCreate(
                    ['supplier_id' => $supplier->id, 'address_type' => 'Communication'],
                    [
                        'same_as_registered' => false,
                        'address_line_1' => trim((string) $comm['address_line_1']),
                        'address_line_2' => $comm['address_line_2'] ?? null,
                        'landmark' => $comm['landmark'] ?? null,
                        'locality' => $comm['locality'] ?? null,
                        'city' => $comm['city'] ?? null,
                        'district' => $comm['district'] ?? null,
                        'state_id' => $commStateId,
                        'state_code' => $commStateId ? ($stateCodes[$commStateId] ?? null) : null,
                        'pincode' => $comm['pincode'] ?? null,
                        'country' => $comm['country'] ?? 'India',
                        'remarks' => $comm['remarks'] ?? null,
                        'is_default' => false,
                        'status' => 'Active',
                    ]
                );
            }
        }

        if (!empty($additional)) {
            SupplierAddress::where('supplier_id', $supplier->id)->where('address_type', 'Additional')->delete();
            foreach ($additional as $add) {
                if (!is_array($add) || empty(trim((string) ($add['address_line_1'] ?? '')))) {
                    continue;
                }
                $addStateId = !empty($add['state_id']) ? (int) $add['state_id'] : null;
                SupplierAddress::create([
                    'supplier_id' => $supplier->id,
                    'address_type' => 'Additional',
                    'same_as_registered' => false,
                    'address_line_1' => trim((string) $add['address_line_1']),
                    'address_line_2' => $add['address_line_2'] ?? null,
                    'landmark' => $add['landmark'] ?? null,
                    'locality' => $add['locality'] ?? null,
                    'city' => $add['city'] ?? null,
                    'district' => $add['district'] ?? null,
                    'state_id' => $addStateId,
                    'state_code' => $addStateId ? ($stateCodes[$addStateId] ?? null) : null,
                    'pincode' => $add['pincode'] ?? null,
                    'country' => $add['country'] ?? 'India',
                    'remarks' => $add['remarks'] ?? null,
                    'is_default' => false,
                    'status' => $add['status'] ?? 'Active',
                ]);
            }
        }
    }

    protected function syncSupplierBankDetails(Supplier $supplier, ?array $bankAccounts): void
    {
        if ($bankAccounts === null) {
            // Legacy flat bank fields fallback
            if (!empty($supplier->bank_name) || !empty($supplier->account_no)) {
                $acctNo = trim((string) ($supplier->account_no ?? ''));
                $existing = $supplier->bankDetails()->orderByDesc('is_default')->first();
                $payload = [
                    'account_holder_name' => $supplier->name,
                    'bank_name' => $supplier->bank_name ?: 'Bank',
                    'branch_name' => $supplier->branch_name,
                    'branch_city' => $supplier->branch_city,
                    'account_number_encrypted' => Crypt::encryptString($acctNo),
                    'account_number_last4' => $acctNo !== '' ? substr($acctNo, -4) : null,
                    'ifsc_code' => $supplier->ifsc_code ?: '',
                    'micr_code' => $supplier->micr_code,
                    'account_type' => $supplier->account_type ?: 'Current',
                    'is_default' => true,
                    'status' => 'Active',
                    'created_by' => Auth::id(),
                ];
                if ($existing) {
                    $existing->update($payload);
                } else {
                    $supplier->bankDetails()->create($payload);
                }
            }
            return;
        }

        $rows = [];
        foreach ($bankAccounts as $row) {
            if (!is_array($row)) {
                continue;
            }
            $bankName = trim((string) ($row['bank_name'] ?? ''));
            $ifsc = strtoupper(trim((string) ($row['ifsc_code'] ?? '')));
            $acct = trim((string) ($row['account_number'] ?? ''));
            $existingId = !empty($row['id']) ? (int) $row['id'] : null;

            if ($bankName === '' && $ifsc === '' && $acct === '' && !$existingId) {
                continue;
            }

            $rows[] = [
                'id' => $existingId,
                'account_holder_name' => trim((string) ($row['account_holder_name'] ?? $supplier->name)),
                'bank_name' => $bankName,
                'branch_name' => $row['branch_name'] ?? null,
                'branch_city' => $row['branch_city'] ?? null,
                'account_number' => $acct,
                'ifsc_code' => $ifsc,
                'micr_code' => $row['micr_code'] ?? null,
                'account_type' => $row['account_type'] ?? 'Current',
                'bank_address' => $row['bank_address'] ?? null,
                'is_default' => filter_var($row['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'status' => ($row['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active',
            ];
        }

        // Enforce single active default bank account
        $hasDefault = false;
        foreach ($rows as &$r) {
            if ($r['status'] === 'Active' && $r['is_default'] && !$hasDefault) {
                $hasDefault = true;
            } else {
                $r['is_default'] = false;
            }
        }
        unset($r);
        if (!$hasDefault) {
            foreach ($rows as &$r) {
                if ($r['status'] === 'Active') {
                    $r['is_default'] = true;
                    break;
                }
            }
            unset($r);
        }

        $keptIds = [];
        foreach ($rows as $r) {
            $existing = $r['id'] ? $supplier->bankDetails()->where('id', $r['id'])->first() : null;
            $plainAcct = $r['account_number'] !== ''
                ? $r['account_number']
                : ($existing ? $existing->decrypted_account_number : '');

            $payload = [
                'account_holder_name' => $r['account_holder_name'],
                'bank_name' => $r['bank_name'],
                'branch_name' => $r['branch_name'],
                'branch_city' => $r['branch_city'],
                'account_number_encrypted' => Crypt::encryptString($plainAcct),
                'account_number_last4' => $plainAcct !== '' ? substr($plainAcct, -4) : null,
                'ifsc_code' => $r['ifsc_code'],
                'micr_code' => $r['micr_code'],
                'account_type' => $r['account_type'],
                'bank_address' => $r['bank_address'],
                'is_default' => $r['is_default'],
                'status' => $r['status'],
            ];

            if ($existing) {
                $existing->update($payload);
                $keptIds[] = $existing->id;
            } else {
                $payload['verification_status'] = 'Pending';
                $payload['created_by'] = Auth::id();
                $created = $supplier->bankDetails()->create($payload);
                $keptIds[] = $created->id;
            }

            if ($r['is_default'] && $r['status'] === 'Active') {
                $supplier->forceFill([
                    'bank_name' => $r['bank_name'],
                    'account_no' => $plainAcct,
                    'ifsc_code' => $r['ifsc_code'],
                    'micr_code' => $r['micr_code'],
                    'branch_name' => $r['branch_name'],
                    'branch_city' => $r['branch_city'],
                    'account_type' => $r['account_type'],
                ])->saveQuietly();
            }
        }

        $supplier->bankDetails()->when(!empty($keptIds), fn($q) => $q->whereNotIn('id', $keptIds))->delete();
    }

    protected function syncSupplierCommercialTerms(Supplier $supplier, ?array $terms): void
    {
        if (!is_array($terms)) {
            if (!$supplier->commercialTerms()->exists()) {
                $pt = trim((string) ($supplier->payment_terms ?? '30 Days Credit'));
                preg_match('/(\d+)/', $pt, $m);
                $supplier->commercialTerms()->create([
                    'payment_terms' => $pt ?: '30 Days Credit',
                    'credit_period_days' => isset($m[1]) ? (int) $m[1] : 30,
                    'currency_code' => 'INR',
                    'status' => 'Active',
                ]);
            }
            return;
        }

        $supplier->commercialTerms()->updateOrCreate(
            ['supplier_id' => $supplier->id, 'status' => 'Active'],
            [
                'payment_terms' => $terms['payment_terms'] ?? ($supplier->payment_terms ?: '30 Days Credit'),
                'credit_period_days' => (int) ($terms['credit_period_days'] ?? 0),
                'credit_limit' => isset($terms['credit_limit']) && $terms['credit_limit'] !== '' ? (float) $terms['credit_limit'] : null,
                'advance_payment_applicable' => filter_var($terms['advance_payment_applicable'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'advance_percentage' => isset($terms['advance_percentage']) && $terms['advance_percentage'] !== '' ? (float) $terms['advance_percentage'] : null,
                'payment_method' => $terms['payment_method'] ?? null,
                'currency_code' => $terms['currency_code'] ?? 'INR',
                'purchase_contact_person' => $terms['purchase_contact_person'] ?? null,
                'delivery_terms' => $terms['delivery_terms'] ?? null,
                'freight_responsibility' => $terms['freight_responsibility'] ?? null,
                'standard_lead_time_days' => isset($terms['standard_lead_time_days']) && $terms['standard_lead_time_days'] !== '' ? (int) $terms['standard_lead_time_days'] : null,
                'minimum_order_value' => isset($terms['minimum_order_value']) && $terms['minimum_order_value'] !== '' ? (float) $terms['minimum_order_value'] : null,
                'remarks' => $terms['remarks'] ?? null,
                'status' => 'Active',
            ]
        );
    }

    protected function storeGstCertificates(Request $request): array
    {
        $paths = [];
        foreach ((array) $request->file('gst_registrations', []) as $idx => $files) {
            if (is_array($files) && !empty($files['certificate']) && $files['certificate']->isValid()) {
                $paths[$idx] = MediaStorage::store($files['certificate'], 'suppliers/gst-certificates');
            }
        }
        return $paths;
    }

    protected function storeInitialDocuments(Request $request, Supplier $supplier): void
    {
        $docFiles = $request->file('documents', []);
        $docMeta = $request->input('documents', []);
        if (!is_array($docFiles)) {
            return;
        }
        foreach ($docFiles as $idx => $files) {
            if (!is_array($files) || empty($files['file']) || !$files['file']->isValid()) {
                continue;
            }
            $file = $files['file'];
            $meta = is_array($docMeta[$idx] ?? null) ? $docMeta[$idx] : [];
            $type = $meta['document_type'] ?? 'Other Documents';
            $path = MediaStorage::store($file, "suppliers/{$supplier->id}/documents");
            $prevVer = (int) SupplierDocument::where('supplier_id', $supplier->id)->where('document_type', $type)->max('version');

            SupplierDocument::create([
                'supplier_id' => $supplier->id,
                'document_type' => $type,
                'document_number' => $meta['document_number'] ?? null,
                'document_name' => $file->getClientOriginalName(),
                'file_reference' => $path,
                'version' => $prevVer + 1,
                'uploaded_by' => Auth::id(),
                'uploaded_at' => now(),
                'expiry_date' => $meta['expiry_date'] ?? null,
                'verification_status' => 'Pending',
                'remarks' => $meta['remarks'] ?? null,
                'status' => 'Active',
            ]);
        }
    }

    protected function generateNextSupplierCode(): string
    {
        $existingCodes = Supplier::withTrashed()
            ->pluck('code')
            ->map(fn($code) => strtoupper((string) $code))
            ->flip()
            ->all();

        $number = 1;
        do {
            $candidate = 'SUP-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            $number++;
        } while (isset($existingCodes[$candidate]));

        return $candidate;
    }
}
