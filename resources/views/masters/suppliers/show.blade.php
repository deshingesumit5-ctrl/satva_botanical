@extends('layouts.app')
@section('title', 'Supplier: ' . $supplier->name)
@section('content')
<div class="container-fluid px-0">
    @php
        $effStatus = $supplier->effective_status;
        $regAddr = $supplier->addresses->firstWhere('address_type', 'Registered');
        $commAddr = $supplier->addresses->firstWhere('address_type', 'Communication');
        $addAddrs = $supplier->addresses->where('address_type', 'Additional');
        $term = $supplier->commercialTerms->firstWhere('status', 'Active') ?? $supplier->commercialTerms->first();
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="page-title mb-0">{{ $supplier->name }}</h2>
                <span class="badge-status badge-status-{{ $effStatus === 'Active' ? 'active' : 'inactive' }}">{{ $effStatus }}</span>
            </div>
            <p class="page-subtitle">
                Code: <strong>{{ $supplier->code }}</strong> |
                Type: {{ $supplier->supplier_type ?: 'N/A' }} |
                Primary GSTIN: <code>{{ $supplier->gstin ?? 'Unregistered' }}</code>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($effStatus === 'Draft' && auth()->user()?->hasPermission('masters.suppliers.submit'))
                <form action="{{ route('masters.suppliers.submit', $supplier) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-info">Submit for Approval</button>
                </form>
            @endif
            @if($effStatus === 'Pending Approval' && auth()->user()?->hasPermission('masters.suppliers.approve'))
                <form action="{{ route('masters.suppliers.approve', $supplier) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-circle me-1"></i> Approve</button>
                </form>
                <form action="{{ route('masters.suppliers.reject', $supplier) }}" method="POST" class="d-inline"
                    onsubmit="const r = prompt('Enter rejection reason:'); if(!r){return false;} this.querySelector('[name=remarks]').value=r;">
                    @csrf
                    <input type="hidden" name="remarks" value="">
                    <button type="submit" class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i> Reject</button>
                </form>
            @endif
            @if($effStatus !== 'Blocked' && auth()->user()?->hasPermission('masters.suppliers.deactivate'))
                <form action="{{ route('masters.suppliers.block', $supplier) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="button" class="btn btn-outline-danger" onclick="confirmAction('Block supplier {{ $supplier->name }} from new transactions?', this.closest('form'))">Block</button>
                </form>
            @endif
            <a href="{{ route('masters.suppliers.edit', $supplier) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <ul class="nav nav-tabs mb-4" id="supplierShowTabs" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabBasic" type="button">Basic & Items</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAddresses" type="button">Addresses</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGst" type="button">GST Registrations ({{ $supplier->gstRegistrations->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabBank" type="button">Bank Details ({{ $supplier->bankDetails->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCommercial" type="button">Commercial Terms</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDocs" type="button">Documents ({{ $supplier->documents->count() }})</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabHistory" type="button">Purchase History</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLedger" type="button">Supplier Ledger</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAudit" type="button">Audit & Approval</button></li>
    </ul>

    <div class="tab-content">
        <!-- Tab 1: Basic Info & Supplied Items -->
        <div class="tab-pane fade show active" id="tabBasic">
            <div class="row g-4">
                <div class="col-md-7">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Basic Information</h6></div>
                        <div class="card-sattva-body p-4">
                            <div class="row g-3">
                                <div class="col-6"><label class="text-muted small">Supplier Code</label><div class="fw-semibold">{{ $supplier->code }}</div></div>
                                <div class="col-6"><label class="text-muted small">Legal / Business Name</label><div class="fw-semibold">{{ $supplier->name }}</div></div>
                                <div class="col-6"><label class="text-muted small">Display Name</label><div class="fw-semibold">{{ $supplier->display_name ?: '-' }}</div></div>
                                <div class="col-6"><label class="text-muted small">Supplier / Business Type</label><div class="fw-semibold">{{ $supplier->supplier_type ?: '-' }} / {{ $supplier->business_type ?: '-' }}</div></div>
                                <div class="col-6"><label class="text-muted small">PAN Number</label><div class="fw-semibold">{{ $supplier->pan ?: '-' }}</div></div>
                                <div class="col-6"><label class="text-muted small">Primary Contact (Designation)</label><div class="fw-semibold">{{ $supplier->contact_person ?: '-' }} @if($supplier->designation)({{ $supplier->designation }})@endif</div></div>
                                <div class="col-6"><label class="text-muted small">Mobile / Alternate</label><div class="fw-semibold">{{ $supplier->mobile ?: '-' }} @if($supplier->alternate_mobile)/ {{ $supplier->alternate_mobile }}@endif</div></div>
                                <div class="col-6"><label class="text-muted small">Email / Alternate</label><div class="fw-semibold">{{ $supplier->email ?: '-' }} @if($supplier->alternate_email)<br>{{ $supplier->alternate_email }}@endif</div></div>
                                <div class="col-6"><label class="text-muted small">Website</label><div class="fw-semibold">{{ $supplier->website ?: '-' }}</div></div>
                                <div class="col-6"><label class="text-muted small">Opening Balance</label><div class="fw-semibold">₹{{ number_format((float) ($supplier->opening_balance ?? 0), 2) }}</div></div>
                                <div class="col-12"><label class="text-muted small">Remarks</label><div class="fw-semibold">{{ $supplier->remarks ?: '-' }}</div></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Supplied Products & Materials ({{ $supplier->items->count() }})</h6></div>
                        <div class="card-sattva-body p-4">
                            @if($supplier->items->count() > 0)
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($supplier->items as $item)
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2">{{ $item->display_name }}</span>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-muted mb-0">No products or materials linked.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Addresses -->
        <div class="tab-pane fade" id="tabAddresses">
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Registered Address</h6></div>
                        <div class="card-sattva-body p-4">
                            <div>{{ $regAddr?->address_line_1 ?? ($supplier->address ?: '-') }}</div>
                            @if($regAddr?->address_line_2)<div>{{ $regAddr->address_line_2 }}</div>@endif
                            <div class="text-muted small mt-1">
                                {{ $regAddr?->locality ? $regAddr->locality . ', ' : '' }}
                                {{ $regAddr?->city ?? $supplier->city }} {{ $regAddr?->district ? '(' . $regAddr->district . ')' : '' }}
                                {{ ($regAddr?->pincode ?? $supplier->pincode) ? ' - ' . ($regAddr?->pincode ?? $supplier->pincode) : '' }}
                            </div>
                            <div class="mt-2"><strong>State:</strong> {{ $regAddr?->state?->display_label ?? $supplier->stateMaster?->display_label ?? ($supplier->state ?: '-') }} @if($regAddr?->state_code ?? $supplier->stateMaster?->gst_state_code)<span class="badge bg-light text-dark border ms-1">Code: {{ $regAddr?->state_code ?? $supplier->stateMaster?->gst_state_code }}</span>@endif</div>
                            @if($regAddr?->landmark ?? $supplier->landmark)<div class="small text-muted">Landmark: {{ $regAddr?->landmark ?? $supplier->landmark }}</div>@endif
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3 d-flex justify-content-between">
                            <h6 class="mb-0 fw-bold">Communication Address</h6>
                            @if($commAddr?->same_as_registered)<span class="badge bg-info-subtle text-info-emphasis">Same as Registered</span>@endif
                        </div>
                        <div class="card-sattva-body p-4">
                            @if($commAddr)
                                <div>{{ $commAddr->address_line_1 }}</div>
                                @if($commAddr->address_line_2)<div>{{ $commAddr->address_line_2 }}</div>@endif
                                <div class="text-muted small mt-1">{{ $commAddr->city }} {{ $commAddr->pincode ? ' - ' . $commAddr->pincode : '' }}</div>
                                <div class="mt-2"><strong>State:</strong> {{ $commAddr->state?->display_label ?? '-' }} @if($commAddr->state_code ?? $commAddr->state?->gst_state_code)<span class="badge bg-light text-dark border ms-1">Code: {{ $commAddr->state_code ?? $commAddr->state?->gst_state_code }}</span>@endif</div>
                            @else
                                <p class="text-muted mb-0">Same as Registered Address / Not separately specified.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: GST Registrations -->
        <div class="tab-pane fade" id="tabGst">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold">GST Registrations</h6>
                    <span class="badge {{ $supplier->gst_registered ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                        {{ $supplier->gst_registered ? 'GST Registered (' . $supplier->gstRegistrations->where('status', 'Active')->count() . ' active)' : 'Unregistered' }}
                    </span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>GSTIN</th>
                                <th>Type</th>
                                <th>State (Code)</th>
                                <th>Registered Address</th>
                                <th>Effective Period</th>
                                <th>Verification</th>
                                <th>Default</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($supplier->gstRegistrations as $reg)
                                <tr>
                                    <td><code>{{ $reg->gstin }}</code></td>
                                    <td>{{ $reg->registration_type ?? 'Regular' }}</td>
                                    <td>{{ $reg->state?->display_label ?? '-' }}</td>
                                    <td class="small">{{ $reg->registration_address ?: '-' }} {{ $reg->gst_pincode ? '(' . $reg->gst_pincode . ')' : '' }}</td>
                                    <td class="small">{{ $reg->effective_from?->format('d-m-Y') ?? ($reg->effective_date?->format('d-m-Y') ?? '-') }} @if($reg->effective_to) → {{ $reg->effective_to->format('d-m-Y') }} @endif</td>
                                    <td>
                                        <span class="badge {{ ($reg->verification_status ?? 'Pending') === 'Verified' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">
                                            {{ $reg->verification_status ?? 'Pending' }}
                                        </span>
                                    </td>
                                    <td>{!! $reg->is_default ? '<span class="badge bg-success">Default</span>' : '-' !!}</td>
                                    <td class="text-end">
                                        @if(($reg->verification_status ?? 'Pending') !== 'Verified' && auth()->user()?->hasPermission('masters.suppliers.edit'))
                                            <form action="{{ route('masters.suppliers.verify-gst', [$supplier, $reg]) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success">Verify</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-3 text-muted">No GST registrations recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 4: Bank Details -->
        <div class="tab-pane fade" id="tabBank">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Bank Accounts</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Account Holder</th>
                                <th>Bank / Branch</th>
                                <th>Account Number</th>
                                <th>IFSC / MICR</th>
                                <th>Type</th>
                                <th>Verification</th>
                                <th>Default</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($supplier->bankDetails as $bd)
                                <tr>
                                    <td class="fw-semibold">{{ $bd->account_holder_name }}</td>
                                    <td>{{ $bd->bank_name }}@if($bd->branch_name)<div class="small text-muted">{{ $bd->branch_name }} {{ $bd->branch_city }}</div>@endif</td>
                                    <td><code>{{ $canViewUnmaskedBank ? ($bd->decrypted_account_number ?: $bd->masked_account_number) : $bd->masked_account_number }}</code></td>
                                    <td><code>{{ $bd->ifsc_code }}</code> @if($bd->micr_code)<div class="small text-muted">MICR: {{ $bd->micr_code }}</div>@endif</td>
                                    <td>{{ $bd->account_type ?: '-' }}</td>
                                    <td>
                                        <span class="badge {{ $bd->verification_status === 'Verified' ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' }}">
                                            {{ $bd->verification_status }}
                                        </span>
                                    </td>
                                    <td>{!! $bd->is_default ? '<span class="badge bg-success">Default</span>' : '-' !!}</td>
                                    <td class="text-end">
                                        @if($bd->verification_status !== 'Verified' && auth()->user()?->hasPermission('masters.suppliers.edit'))
                                            <form action="{{ route('masters.suppliers.verify-bank', [$supplier, $bd]) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success">Verify</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-3 text-muted">No bank accounts recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 5: Commercial Terms -->
        <div class="tab-pane fade" id="tabCommercial">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Commercial & Payment Terms</h6></div>
                <div class="card-sattva-body p-4">
                    <div class="row g-3">
                        <div class="col-md-3"><label class="text-muted small">Payment Terms</label><div class="fw-semibold">{{ $term?->payment_terms ?? ($supplier->payment_terms ?: '-') }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Credit Period</label><div class="fw-semibold">{{ $term ? ($term->credit_period_days . ' Days') : '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Credit Limit</label><div class="fw-semibold">{{ $term?->credit_limit !== null ? '₹' . number_format((float) $term->credit_limit, 2) : 'No Limit Set' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Advance Payment</label><div class="fw-semibold">{{ $term?->advance_payment_applicable ? ('Yes (' . ($term->advance_percentage ?? 0) . '%)') : 'No' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Preferred Method</label><div class="fw-semibold">{{ $term?->payment_method ?: '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Currency</label><div class="fw-semibold">{{ $term?->currency_code ?? 'INR' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Standard Lead Time</label><div class="fw-semibold">{{ $term?->standard_lead_time_days !== null ? ($term->standard_lead_time_days . ' Days') : '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Min Order Value</label><div class="fw-semibold">{{ $term?->minimum_order_value !== null ? '₹' . number_format((float) $term->minimum_order_value, 2) : '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Freight Responsibility</label><div class="fw-semibold">{{ $term?->freight_responsibility ?: '-' }}</div></div>
                        <div class="col-md-8"><label class="text-muted small">Delivery Terms</label><div class="fw-semibold">{{ $term?->delivery_terms ?: '-' }}</div></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 6: Documents -->
        <div class="tab-pane fade" id="tabDocs">
            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Upload / Replace Document</h6></div>
                <div class="card-sattva-body p-3">
                    <form action="{{ route('masters.suppliers.documents.upload', $supplier) }}" method="POST" enctype="multipart/form-data" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-3">
                            <label class="form-label small required">Document Type</label>
                            <select name="document_type" class="form-select form-select-sm" required>
                                <option value="PAN Card">PAN Card</option>
                                <option value="GST Registration Certificate">GST Registration Certificate</option>
                                <option value="Cancelled Cheque">Cancelled Cheque</option>
                                <option value="Business Registration Certificate">Business Registration Certificate</option>
                                <option value="MSME / Udyam Certificate">MSME / Udyam Certificate</option>
                                <option value="Address Proof">Address Proof</option>
                                <option value="Other Documents">Other Documents</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Doc Number</label>
                            <input type="text" name="document_number" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Expiry Date</label>
                            <input type="date" name="expiry_date" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small required">File</label>
                            <input type="file" name="file" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-primary-sattva w-100">Upload</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card card-sattva">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Type</th><th>Number</th><th>File Name</th><th>Version</th><th>Uploaded By</th><th>Expiry</th><th>Status</th><th class="text-end">Download</th></tr>
                        </thead>
                        <tbody>
                            @forelse($supplier->documents as $doc)
                                <tr>
                                    <td class="fw-semibold">{{ $doc->document_type }}</td>
                                    <td>{{ $doc->document_number ?: '-' }}</td>
                                    <td>{{ $doc->document_name }}</td>
                                    <td>v{{ $doc->version }}</td>
                                    <td class="small">{{ $doc->uploadedByUser?->name ?? '-' }}<div class="text-muted">{{ $doc->uploaded_at?->format('d-m-Y H:i') }}</div></td>
                                    <td class="small">{{ $doc->expiry_date?->format('d-m-Y') ?? '-' }}</td>
                                    <td><span class="badge-status badge-status-{{ strtolower($doc->status) }}">{{ $doc->status }}</span></td>
                                    <td class="text-end">
                                        <a href="{{ route('masters.suppliers.documents.download', [$supplier, $doc]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center py-3 text-muted">No documents uploaded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 7: Purchase History (Live Derived) -->
        <div class="tab-pane fade" id="tabHistory">
            <div class="row g-3 mb-4">
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Total POs</div><div class="fs-5 fw-bold">{{ $purchaseSummary['total_pos'] }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Open POs</div><div class="fs-5 fw-bold">{{ $purchaseSummary['open_pos'] }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">GRN Qty</div><div class="fs-5 fw-bold">{{ number_format($purchaseSummary['total_grn_qty'], 2) }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">PO Value</div><div class="fs-5 fw-bold">₹{{ number_format($purchaseSummary['total_po_value'], 2) }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Invoice Value</div><div class="fs-5 fw-bold">₹{{ number_format($purchaseSummary['total_invoice_val'], 2) }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Last Purchase</div><div class="fs-6 fw-bold">{{ $purchaseSummary['last_purchase_date'] }}</div></div></div>
            </div>
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Recent Purchase Orders</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light"><tr><th>PO Number</th><th>Date</th><th>Total Amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($purchaseOrders->take(15) as $po)
                                <tr>
                                    <td><a href="{{ route('purchase.orders.show', $po) }}">{{ $po->po_number }}</a></td>
                                    <td>{{ $po->po_date?->format('d-m-Y') }}</td>
                                    <td>₹{{ number_format((float) $po->total_amount, 2) }}</td>
                                    <td><span class="badge bg-light text-dark border">{{ $po->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center py-3 text-muted">No purchase orders recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tab 8: Supplier Ledger Summary (Live Derived) -->
        <div class="tab-pane fade" id="tabLedger">
            <div class="row g-3 mb-4">
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Opening Balance</div><div class="fs-5 fw-bold">₹{{ number_format($ledgerSummary['opening_balance'], 2) }}</div></div></div>
                <div class="col-md-3"><div class="card card-sattva p-3"><div class="small text-muted">Total Billed (Credit)</div><div class="fs-5 fw-bold">₹{{ number_format($ledgerSummary['total_credit'], 2) }}</div></div></div>
                <div class="col-md-3"><div class="card card-sattva p-3"><div class="small text-muted">Total Paid (Debit)</div><div class="fs-5 fw-bold text-success">₹{{ number_format($ledgerSummary['total_debit'], 2) }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Outstanding Payable</div><div class="fs-5 fw-bold text-danger">₹{{ number_format($ledgerSummary['outstanding_payable'], 2) }}</div></div></div>
                <div class="col-md-2"><div class="card card-sattva p-3"><div class="small text-muted">Last Payment</div><div class="fs-6 fw-bold">{{ $ledgerSummary['last_payment_date'] }}</div></div></div>
            </div>
        </div>

        <!-- Tab 9: Audit & Approval Trail -->
        <div class="tab-pane fade" id="tabAudit">
            <div class="row g-4">
                <div class="col-md-5">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Approval & Status History</h6></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead class="table-light"><tr><th>Action</th><th>By</th><th>At</th><th>Remarks</th></tr></thead>
                                <tbody>
                                    @forelse($supplier->approvalHistories as $ah)
                                        <tr>
                                            <td class="fw-semibold">{{ $ah->action }}</td>
                                            <td>{{ $ah->actionByUser?->name ?? 'System' }}</td>
                                            <td>{{ $ah->action_at?->format('d-m-Y H:i') }}</td>
                                            <td>{{ $ah->remarks ?: '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center py-3 text-muted">No approval events yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-7">
                    <div class="card card-sattva">
                        <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Master Audit Trail</h6></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead class="table-light"><tr><th>Time</th><th>User</th><th>Action</th><th>Reason</th></tr></thead>
                                <tbody>
                                    @forelse($auditLogs as $log)
                                        <tr>
                                            <td>{{ $log->created_at?->format('d-m-Y H:i') }}</td>
                                            <td>{{ $log->user_name }}</td>
                                            <td><code>{{ $log->action }}</code></td>
                                            <td>{{ $log->reason ?: '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center py-3 text-muted">No audit logs found.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
