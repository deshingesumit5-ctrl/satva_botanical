@extends('layouts.app')
@section('title', 'Storage Location Details — ' . $location->location_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $location->location_code }} <span class="text-muted fs-5">— {{ $location->name }}</span></h2>
                <p class="page-subtitle mb-0">Path: <code>{{ $location->full_hierarchy }}</code></p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('masters.locations.create', ['parent_location_id' => $location->id]) }}" class="btn btn-outline-success">
                    <i class="bi bi-plus-lg me-1"></i> Add Child Location
                </a>
                @if($activeStructure)
                    <a href="{{ route('masters.bulk-locations.create', ['warehouse_id' => $location->warehouse_id]) }}" class="btn btn-outline-primary">
                        <i class="bi bi-grid-3x3-gap me-1"></i> Incremental Add Children
                    </a>
                @endif
                <a href="{{ route('masters.locations.edit', $location) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.locations.index', ['warehouse_id' => $location->warehouse_id]) }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabBasic" type="button">Basic Details</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabChildren" type="button">Child Locations ({{ $children->total() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabInventory" type="button">Inventory & Lots ({{ $lots->count() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAudit" type="button">Audit Trail ({{ $location->audits->count() }})</button></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="tabBasic">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="card card-sattva h-100">
                            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Location Metadata</h6></div>
                            <div class="card-sattva-body small row g-2">
                                <div class="col-5 text-muted">Location ID</div><div class="col-7 fw-semibold">#{{ $location->id }}</div>
                                <div class="col-5 text-muted">Location Code</div><div class="col-7 fw-semibold">{{ $location->location_code }}</div>
                                <div class="col-5 text-muted">Warehouse</div><div class="col-7">{{ $location->warehouse?->code }} - {{ $location->warehouse?->name }}</div>
                                <div class="col-5 text-muted">Location Type</div><div class="col-7">{{ $location->locationType?->name ?? 'General' }}</div>
                                <div class="col-5 text-muted">Parent Location</div>
                                <div class="col-7">
                                    @if($location->parent)
                                        <a href="{{ route('masters.locations.show', $location->parent) }}">{{ $location->parent->location_code }}</a>
                                    @else
                                        Warehouse Root
                                    @endif
                                </div>
                                <div class="col-5 text-muted">Creation Type</div><div class="col-7">{{ $location->creation_type ?? 'Manual' }}</div>
                                <div class="col-5 text-muted">Structure Version</div><div class="col-7">{{ $location->configuration_version ? 'V' . $location->configuration_version : '-' }}</div>
                                <div class="col-5 text-muted">Generation Ref</div><div class="col-7">{{ $location->generationLog?->generation_code ?? '-' }}</div>
                                <div class="col-5 text-muted">Status</div><div class="col-7"><x-status-badge :status="$location->status" /></div>
                                @if($location->deactivation_reason)
                                    <div class="col-5 text-muted">Deactivation Reason</div><div class="col-7 text-danger">{{ $location->deactivation_reason }}</div>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card card-sattva h-100">
                            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Occupancy & Status Action</h6></div>
                            <div class="card-sattva-body small">
                                <div class="mb-3">
                                    <div><strong>Inventory Storage Allowed:</strong> {{ $location->is_inventory_storage ? 'Yes' : 'No' }}</div>
                                    <div><strong>Occupancy Status:</strong> <span class="badge bg-info-subtle text-info-emphasis">{{ $occupancy['status'] }}</span></div>
                                    <div><strong>Current Stock Qty:</strong> {{ number_format($occupancy['qty'], 4) }} ({{ $occupancy['lot_count'] }} lot(s))</div>
                                    @if($location->capacity)
                                        <div><strong>Configured Capacity:</strong> {{ (float) $location->capacity }} {{ $location->capacityUom?->code }}</div>
                                    @endif
                                </div>
                                <hr>
                                <form action="{{ route('masters.locations.toggle-status', $location) }}" method="POST">
                                    @csrf
                                    @if($location->status === 'Active')
                                        <label class="form-label required small">Deactivation Reason</label>
                                        <input type="text" name="deactivation_reason" class="form-control form-control-sm mb-2" placeholder="Enter mandatory reason to deactivate" required>
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="deactivate_descendants" value="1" id="cascadeDeact">
                                            <label class="form-check-label small" for="cascadeDeact">Also deactivate empty child locations</label>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-outline-warning">Deactivate Location</button>
                                    @else
                                        <button type="submit" class="btn btn-sm btn-outline-success">Activate Location</button>
                                    @endif
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabChildren">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Code</th><th>Name</th><th>Type</th><th class="text-center">Children</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse($children as $child)
                                    <tr>
                                        <td class="fw-semibold">{{ $child->location_code }}</td>
                                        <td>{{ $child->name }}</td>
                                        <td>{{ $child->locationType?->name ?? '-' }}</td>
                                        <td class="text-center">{{ $child->children_count }}</td>
                                        <td><x-status-badge :status="$child->status" /></td>
                                        <td class="text-end"><a href="{{ route('masters.locations.show', $child) }}" class="btn btn-sm btn-outline-secondary">Open</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center py-3 text-muted">No child locations under this node.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($children->hasPages())
                        <div class="p-3 border-top">{{ $children->links() }}</div>
                    @endif
                </div>
            </div>

            <div class="tab-pane fade" id="tabInventory">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Lot No</th><th>Item</th><th>UOM</th><th class="text-end">Available</th><th class="text-end">Reserved</th><th>QC Status</th></tr></thead>
                            <tbody>
                                @forelse($lots as $lot)
                                    <tr>
                                        <td class="fw-semibold">{{ $lot->lot_number }}</td>
                                        <td>{{ $lot->material?->name ?? $lot->product?->name }}</td>
                                        <td>{{ $lot->material?->baseUom?->code ?? $lot->product?->baseUom?->code ?? '-' }}</td>
                                        <td class="text-end">{{ (float) $lot->available_qty }}</td>
                                        <td class="text-end">{{ (float) $lot->reserved_qty }}</td>
                                        <td>{{ $lot->qc_status }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center py-3 text-muted">Location is currently empty.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabAudit">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Date</th><th>Action</th><th>Old</th><th>New</th><th>Reason</th><th>By</th></tr></thead>
                            <tbody>
                                @forelse($location->audits as $a)
                                    <tr>
                                        <td class="small">{{ $a->modified_at?->format('d-m-Y H:i') }}</td>
                                        <td class="fw-semibold small">{{ $a->action_type }}</td>
                                        <td class="small text-muted">{{ $a->previous_value ?? '-' }}</td>
                                        <td class="small">{{ $a->updated_value ?? '-' }}</td>
                                        <td class="small">{{ $a->reason ?? '-' }}</td>
                                        <td class="small">{{ $a->modifiedByUser?->name ?? 'System' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center py-3 text-muted">No audit records yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
