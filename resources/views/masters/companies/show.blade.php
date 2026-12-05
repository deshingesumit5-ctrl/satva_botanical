@extends('layouts.app')
@section('title', 'Company Details — ' . $company->company_name)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">{{ $company->company_name }} <span class="text-muted fs-5">({{ $company->company_code ?? 'COMP' }})</span></h2>
                <p class="page-subtitle mb-0">Company legal profile, GST registrations, plants, and warehouses.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.companies.edit', $company) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit Company</a>
                <a href="{{ route('masters.companies.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Organization Profile</h6></div>
                    <div class="card-sattva-body small row g-2">
                        <div class="col-5 text-muted">Code</div><div class="col-7 fw-semibold">{{ $company->company_code ?? '-' }}</div>
                        <div class="col-5 text-muted">Legal Name</div><div class="col-7 fw-semibold">{{ $company->company_name }}</div>
                        <div class="col-5 text-muted">Short Name</div><div class="col-7">{{ $company->short_name ?? '-' }}</div>
                        <div class="col-5 text-muted">PAN / CIN</div><div class="col-7">{{ $company->pan ?? '-' }} / {{ $company->cin_no ?? '-' }}</div>
                        <div class="col-5 text-muted">Ayush / Drug License</div><div class="col-7">{{ $company->drug_license_no ?: '-' }}</div>
                        <div class="col-5 text-muted">Registered Address</div><div class="col-7">{{ $company->address ?? '-' }}, {{ $company->city }} {{ $company->stateMaster?->state_name }} {{ $company->pincode }}</div>
                        <div class="col-5 text-muted">Communication Address</div><div class="col-7">{{ $company->communication_address ?? '-' }}</div>
                        <div class="col-5 text-muted">Contact</div><div class="col-7">{{ $company->contact_person ?? '-' }} | {{ $company->contact_number ?? '-' }} | {{ $company->email ?? '-' }}</div>
                        <div class="col-5 text-muted">Status</div><div class="col-7"><x-status-badge :status="$company->status" /></div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">GST Registrations & Units</h6></div>
                    <div class="card-sattva-body small">
                        <div><strong>GST Registered:</strong> {{ $company->gst_registered ? 'Yes' : 'No' }}</div>
                        <div><strong>Primary GSTIN:</strong> {{ $company->gstin ?? '-' }}</div>
                        <ul class="mt-2 mb-3">
                            @forelse($company->gstRegistrations as $reg)
                                <li><code>{{ $reg->gstin }}</code> — {{ $reg->state?->display_label }} {{ $reg->is_default ? '(Default)' : '' }}</li>
                            @empty
                                <li class="text-muted">No GST registrations recorded.</li>
                            @endforelse
                        </ul>
                        <div><strong>Linked Plants:</strong> {{ $company->plants->count() }} | <strong>Linked Warehouses:</strong> {{ $company->warehouses->count() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
