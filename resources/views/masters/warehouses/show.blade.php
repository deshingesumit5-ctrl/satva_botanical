@extends('layouts.app')
@section('title', 'Warehouse Details — ' . $warehouse->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $warehouse->name }} <span class="text-muted fs-5">({{ $warehouse->code }})</span></h2>
                <p class="page-subtitle mb-0">Warehouse profile, storage configuration status, and posted inventory summary.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.warehouses.edit', $warehouse) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit Warehouse
                </a>
                <a href="{{ route('masters.warehouses.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Basic Information</h6></div>
                    <div class="card-sattva-body">
                        <div class="row g-2 small">
                            <div class="col-5 text-muted">Warehouse ID</div><div class="col-7 fw-semibold">#{{ $warehouse->id }}</div>
                            <div class="col-5 text-muted">Warehouse Code</div><div class="col-7 fw-semibold">{{ $warehouse->code }}</div>
                            <div class="col-5 text-muted">Warehouse Name</div><div class="col-7 fw-semibold">{{ $warehouse->name }}</div>
                            <div class="col-5 text-muted">Warehouse Type</div><div class="col-7">{{ $warehouse->display_type }}</div>
                            <div class="col-5 text-muted">Plant</div><div class="col-7">{{ $warehouse->plant?->name ?? '-' }}</div>
                            <div class="col-5 text-muted">Storage Condition</div><div class="col-7">{{ $warehouse->storage_condition ?? 'Ambient' }}</div>
                            <div class="col-5 text-muted">Description</div><div class="col-7">{{ $warehouse->description ?: '-' }}</div>
                            <div class="col-5 text-muted">Address</div>
                            <div class="col-7">
                                {{ $warehouse->address_line_1 ?? $warehouse->address ?? '-' }}
                                @if($warehouse->address_line_2)<br>{{ $warehouse->address_line_2 }}@endif
                                @if($warehouse->city || $warehouse->state)
                                    <br>{{ $warehouse->city }}{{ $warehouse->city && $warehouse->state ? ', ' : '' }}{{ $warehouse->state?->state_name }} {{ $warehouse->pincode }}
                                @endif
                                @if($warehouse->country)<br>{{ $warehouse->country }}@endif
                            </div>
                            <div class="col-5 text-muted">Contact</div>
                            <div class="col-7">
                                {{ $warehouse->contact_person ?? '-' }}
                                @if($warehouse->contact_number) | {{ $warehouse->contact_number }} @endif
                                @if($warehouse->email)<br>{{ $warehouse->email }}@endif
                            </div>
                            <div class="col-5 text-muted">Default Warehouse</div>
                            <div class="col-7">
                                <span class="badge {{ $warehouse->is_default ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted' }}">
                                    {{ $warehouse->is_default ? 'Yes (Default)' : 'No' }}
                                </span>
                            </div>
                            <div class="col-5 text-muted">Status</div><div class="col-7"><x-status-badge :status="$warehouse->status" /></div>
                            <div class="col-5 text-muted">Remarks</div><div class="col-7">{{ $warehouse->remarks ?: '-' }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Storage Configuration</h6></div>
                    <div class="card-sattva-body">
                        <div class="row g-2 small mb-3">
                            <div class="col-6 text-muted">Detailed Location Tracking</div>
                            <div class="col-6">
                                <span class="badge {{ $warehouse->detailed_location_tracking ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                                    {{ $warehouse->detailed_location_tracking ? 'Enabled (Yes)' : 'Disabled (Warehouse Level)' }}
                                </span>
                            </div>
                            <div class="col-6 text-muted">Storage Configuration Status</div>
                            <div class="col-6 fw-semibold">{{ $warehouse->detailed_location_tracking ? ($warehouse->storage_configuration_status ?? 'Not Configured') : 'Not Applicable / Warehouse Level' }}</div>
                            <div class="col-6 text-muted">Active Location Structure Configuration</div>
                            <div class="col-6 fw-semibold">
                                @if($activeStructure)
                                    <a href="{{ route('masters.location-structures.show', $activeStructure) }}" class="text-decoration-none">
                                        {{ $activeStructure->configuration_name }} ({{ $activeStructure->configuration_code }})
                                    </a>
                                @else
                                    {{ $warehouse->detailed_location_tracking ? 'Not Configured' : 'Not Applicable' }}
                                @endif
                            </div>
                            <div class="col-6 text-muted">Configuration Version</div>
                            <div class="col-6">{{ $activeStructure ? 'V' . $activeStructure->version_number . ' (' . $activeStructure->status . ')' : '-' }}</div>
                            <div class="col-6 text-muted">Total Configured Levels</div>
                            <div class="col-6">{{ $activeStructure ? $activeStructure->total_levels : '-' }}</div>
                            <div class="col-6 text-muted">Location Hierarchy Summary</div>
                            <div class="col-6 fw-semibold">{{ $hierarchySummary ?: '-' }}</div>
                            <div class="col-6 text-muted">Number of Storage Locations</div>
                            <div class="col-6 fw-semibold">{{ $locationCount }} ({{ $activeLocationCount }} Active)</div>
                        </div>
                        <div class="alert alert-light border small mb-0">
                            Storage hierarchy levels, bulk location generation, and active storage bins/locations are managed separately in Storage Location Configuration and Management modules.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Posted Warehouse Inventory Summary</h6>
                <span class="badge bg-success-subtle text-success-emphasis">Excludes Draft Material Provisional Setups</span>
            </div>
            <div class="card-sattva-body">
                <div class="row g-3 text-center">
                    <div class="col-md-3 col-6"><div class="p-3 border rounded"><div class="text-muted small">Active Materials</div><div class="fs-5 fw-bold">{{ $inventorySummary['total_materials'] }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-3 border rounded"><div class="text-muted small">Active Lots</div><div class="fs-5 fw-bold">{{ $inventorySummary['total_active_lots'] }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-3 border rounded"><div class="text-muted small">Physical Stock</div><div class="fs-5 fw-bold">{{ number_format($inventorySummary['total_physical_stock'], 3) }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-3 border rounded"><div class="text-muted small">Available Stock</div><div class="fs-5 fw-bold text-success">{{ number_format($inventorySummary['total_available_stock'], 3) }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-2 border rounded"><div class="text-muted small">Reserved Stock</div><div class="fw-bold">{{ number_format($inventorySummary['total_reserved_stock'], 3) }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-2 border rounded"><div class="text-muted small">QC Pending Stock</div><div class="fw-bold">{{ number_format($inventorySummary['qc_pending_stock'], 3) }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-2 border rounded"><div class="text-muted small">QC Hold / Rejected</div><div class="fw-bold">{{ number_format($inventorySummary['qc_hold_stock'], 3) }}</div></div></div>
                    <div class="col-md-3 col-6"><div class="p-2 border rounded"><div class="text-muted small">Expired Stock</div><div class="fw-bold text-danger">{{ number_format($inventorySummary['expired_stock'], 3) }}</div></div></div>
                </div>
            </div>
        </div>

        @if($draftReferences->isNotEmpty())
            <div class="card card-sattva mb-4 border-warning">
                <div class="card-sattva-header bg-warning-subtle"><h6 class="mb-0 fw-bold text-dark">Provisional Draft Material References (Not Posted Stock)</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Material Code</th><th>Material Name</th><th>Lot Ref</th><th>Provisional Qty</th></tr></thead>
                        <tbody>
                            @foreach($draftReferences as $ref)
                                <tr>
                                    <td class="fw-semibold">{{ $ref->material_code }}</td>
                                    <td>{{ $ref->material_name }}</td>
                                    <td>{{ $ref->lot_number }}</td>
                                    <td>{{ (float) $ref->quantity }} <span class="badge bg-warning-subtle text-warning-emphasis ms-1">Draft Only</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="card card-sattva">
            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Configuration History</h6></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Field</th><th>Old</th><th>New</th><th>Reason</th><th>By</th></tr></thead>
                    <tbody>
                        @forelse($warehouse->configurationHistories as $h)
                            <tr>
                                <td class="small">{{ $h->changed_at?->format('d-m-Y H:i') }}</td>
                                <td class="fw-semibold small">{{ $h->configuration_field }}</td>
                                <td class="small text-muted">{{ $h->old_value ?? '-' }}</td>
                                <td class="small">{{ $h->new_value ?? '-' }}</td>
                                <td class="small">{{ $h->change_reason ?? '-' }}</td>
                                <td class="small">{{ $h->changedByUser?->name ?? 'System' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-3 text-muted small">No configuration changes logged yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
