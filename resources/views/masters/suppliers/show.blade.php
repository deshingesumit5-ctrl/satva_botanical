@extends('layouts.app')
@section('title', 'Supplier: ' . $supplier->name)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h2 class="page-title mb-0">{{ $supplier->name }}</h2>
                    <span
                        class="badge-status badge-status-{{ strtolower($supplier->status) }}">{{ $supplier->status }}</span>
                </div>
                <p class="page-subtitle">Supplier Code: {{ $supplier->supplier_code }} | GSTIN:
                    {{ $supplier->gstin ?? 'N/A' }}</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.suppliers.edit', $supplier) }}" class="btn btn-primary-sattva"><i
                        class="bi bi-pencil me-1"></i> Edit</a>
                <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary"><i
                        class="bi bi-arrow-left me-1"></i> Back</a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-6">
                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">Contact & Tax Details</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        <div class="row g-3">
                            <div class="col-6"><label class="text-muted small">Company Name</label>
                                <div class="fw-semibold">{{ $supplier->name }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Contact Name</label>
                                <div class="fw-semibold">{{ $supplier->contact_person ?? '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Mobile No.</label>
                                <div class="fw-semibold">{{ $supplier->mobile ?? '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Email</label>
                                <div class="fw-semibold">{{ $supplier->email ?? '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">GSTIN</label>
                                <div class="fw-semibold">{{ $supplier->gstin ?? '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">PAN No</label>
                                <div class="fw-semibold">{{ $supplier->pan ?? '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Opening Balance Amount</label>
                                <div class="fw-semibold">₹{{ number_format((float) ($supplier->opening_balance ?? 0), 2) }}
                                </div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Payment Terms</label>
                                <div class="fw-semibold">{{ $supplier->payment_terms ?? '-' }}</div>
                            </div>
                            <div class="col-12"><label class="text-muted small">Remarks</label>
                                <div class="fw-semibold">{{ $supplier->remarks ?: '-' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">Supplied Products & Materials ({{ $supplier->items->count() }})</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        @if($supplier->items->count() > 0)
                            <div class="d-flex flex-wrap gap-2">
                                @foreach($supplier->items as $item)
                                    <span
                                        class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2">
                                        {{ $item->display_name }}
                                    </span>
                                @endforeach
                            </div>
                        @else
                            <p class="text-muted mb-0">No products or materials linked.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">Address & Location</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        <div class="row g-3">
                            <div class="col-6"><label class="text-muted small">Address State</label>
                                <div class="fw-semibold">{{ $supplier->stateMaster?->display_label ?? ($supplier->state ?: '-') }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">City / Pincode</label>
                                <div class="fw-semibold">
                                    {{ $supplier->city ?: '-' }}{{ $supplier->pincode ? ' - ' . $supplier->pincode : '' }}
                                </div>
                            </div>
                            <div class="col-12"><label class="text-muted small">Address</label>
                                <div class="fw-semibold">{{ $supplier->address ?? '-' }}</div>
                            </div>
                            <div class="col-12"><label class="text-muted small">Landmark</label>
                                <div class="fw-semibold">{{ $supplier->landmark ?: '-' }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 fw-bold">GST Registrations</h6>
                        <span class="badge {{ $supplier->gst_registered ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                            {{ $supplier->gst_registered ? 'GST Registered' : 'Unregistered' }}
                        </span>
                    </div>
                    <div class="card-sattva-body p-3">
                        @if($supplier->gstRegistrations->isNotEmpty())
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>GSTIN</th>
                                            <th>GST State (Code)</th>
                                            <th>Status</th>
                                            <th>Default</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($supplier->gstRegistrations as $reg)
                                            <tr>
                                                <td><code>{{ $reg->gstin }}</code></td>
                                                <td>{{ $reg->state?->display_label ?? '-' }}</td>
                                                <td><span class="badge-status badge-status-{{ strtolower($reg->status) }}">{{ $reg->status }}</span></td>
                                                <td>{!! $reg->is_default ? '<span class="badge bg-success">Default</span>' : '-' !!}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="text-muted small mb-0">No active GST registrations on file.</p>
                        @endif
                    </div>
                </div>

                <div class="card card-sattva mb-4">
                    <div class="card-header bg-white py-3">
                        <h6 class="mb-0 fw-bold">Bank Details</h6>
                    </div>
                    <div class="card-sattva-body p-4">
                        <div class="row g-3">
                            <div class="col-6"><label class="text-muted small">Bank Name</label>
                                <div class="fw-semibold">{{ $supplier->bank_name ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Account No</label>
                                <div class="fw-semibold">{{ $supplier->account_no ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">IFSC Code</label>
                                <div class="fw-semibold">{{ $supplier->ifsc_code ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">MICR Code</label>
                                <div class="fw-semibold">{{ $supplier->micr_code ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Branch Name</label>
                                <div class="fw-semibold">{{ $supplier->branch_name ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Branch City</label>
                                <div class="fw-semibold">{{ $supplier->branch_city ?: '-' }}</div>
                            </div>
                            <div class="col-6"><label class="text-muted small">Account Type</label>
                                <div class="fw-semibold">{{ $supplier->account_type ?: '-' }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection