@extends('layouts.app')
@section('title', 'Customer: ' . $customer->name)
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="page-title mb-0">{{ $customer->name }}</h2>
                <span class="badge-status badge-status-{{ strtolower($customer->status) }}">{{ $customer->status }}</span>
            </div>
            <p class="page-subtitle">Customer Code: {{ $customer->customer_code }} | GSTIN: {{ $customer->gstin ?? 'N/A' }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('masters.customers.edit', $customer) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('masters.customers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-6">
            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Commercial & Terms</h6></div>
                <div class="card-sattva-body p-4">
                    <div class="row g-3">
                        <div class="col-6"><label class="text-muted small">Contact Person</label><div class="fw-semibold">{{ $customer->contact_person ?? '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Mobile</label><div class="fw-semibold">{{ $customer->mobile ?? '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Email</label><div class="fw-semibold">{{ $customer->email ?? '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Payment Terms</label><div class="fw-semibold">{{ $customer->payment_terms_days ?? 30 }} Days</div></div>
                        <div class="col-6"><label class="text-muted small">Credit Limit</label><div class="fw-semibold text-success">₹{{ number_format($customer->credit_limit ?? 0, 2) }}</div></div>
                        <div class="col-6"><label class="text-muted small">Opening Balance</label><div class="fw-semibold">₹{{ number_format((float) ($customer->opening_balance ?? 0), 2) }}</div></div>
                        <div class="col-6"><label class="text-muted small">PAN</label><div class="fw-semibold">{{ $customer->pan ?? '-' }}</div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Addresses</h6></div>
                <div class="card-sattva-body p-4">
                    <div class="mb-3">
                        <label class="text-muted small">Billing Address</label>
                        <p class="mb-0">{{ $customer->billing_address ?? 'No billing address provided.' }}</p>
                    </div>
                    <div>
                        <label class="text-muted small">Shipping Address</label>
                        <p class="mb-2">{{ $customer->shipping_address ?? 'Same as billing address.' }}</p>
                    </div>
                    <div class="row g-2">
                        <div class="col-4"><label class="text-muted small">City</label><div class="fw-semibold">{{ $customer->city ?? '-' }}</div></div>
                        <div class="col-5"><label class="text-muted small">Address State</label><div class="fw-semibold">{{ $customer->stateMaster?->display_label ?? ($customer->state ?: '-') }}</div></div>
                        <div class="col-3"><label class="text-muted small">State Code</label><div class="fw-semibold">{{ $customer->state_code ?: ($customer->stateMaster?->gst_state_code ?: '-') }}</div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold">GST Registrations</h6>
            <span class="badge {{ $customer->gst_registered ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                {{ $customer->gst_registered ? 'GST Registered' : 'Unregistered' }}
            </span>
        </div>
        <div class="card-sattva-body p-3">
            @if($customer->gstRegistrations->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>GSTIN</th>
                                <th>GST State (Code)</th>
                                <th>Registration Address</th>
                                <th>Status</th>
                                <th>Default</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($customer->gstRegistrations as $reg)
                                <tr>
                                    <td><code>{{ $reg->gstin }}</code></td>
                                    <td>{{ $reg->state?->display_label ?? '-' }}</td>
                                    <td>{{ $reg->registration_address ?? '-' }}</td>
                                    <td><span class="badge-status badge-status-{{ strtolower($reg->status) }}">{{ $reg->status }}</span></td>
                                    <td>{!! $reg->is_default ? '<span class="badge bg-success">Default</span>' : '-' !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-muted small mb-0">No GST registrations on file.</p>
            @endif
        </div>
    </div>
</div>
@endsection