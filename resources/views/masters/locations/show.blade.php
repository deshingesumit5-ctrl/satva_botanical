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
                @if($location->status === 'Active' && (!$location->locationType || $location->locationType->can_have_children))
                    <a href="{{ route('masters.locations.create', ['parent_location_id' => $location->id]) }}" class="btn btn-outline-success">
                        <i class="bi bi-plus-lg me-1"></i> Add Child Location
                    </a>
                    <a href="{{ route('masters.bulk-locations.create', ['warehouse_id' => $location->warehouse_id, 'generation_type' => 'Incremental', 'target_parent_location_id' => $location->id]) }}" class="btn btn-outline-primary">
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
                                <div class="col-5 text-muted">Location Name</div><div class="col-7 fw-semibold">{{ $location->name }}</div>
                                <div class="col-5 text-muted">Warehouse</div><div class="col-7">{{ $location->warehouse?->code }} - {{ $location->warehouse?->name }}</div>
                                <div class="col-5 text-muted">Location Type</div><div class="col-7">{{ $location->locationType?->name ?? 'General' }}</div>
                                <div class="col-5 text-muted">Parent Location</div>
                                <div class="col-7">
                                    @if($location->parent)
                                        <a href="{{ route('masters.locations.show', $location->parent) }}">{{ $location->parent->location_code }} — {{ $location->parent->name }}</a>
                                    @else
                                        Warehouse Root
                                    @endif
                                </div>
                                <div class="col-5 text-muted">Hierarchy Path</div><div class="col-7 font-monospace">{{ $location->full_hierarchy }}</div>
                                <div class="col-5 text-muted">Creation Type</div><div class="col-7">{{ $location->creation_type ?? 'Manual' }}</div>
                                <div class="col-5 text-muted">Structure Version</div><div class="col-7">{{ $location->configuration_version ? 'V' . $location->configuration_version : '-' }}</div>
                                <div class="col-5 text-muted">Generation Ref</div><div class="col-7">{{ $location->generationLog?->generation_code ?? '-' }}</div>
                                <div class="col-5 text-muted">Remarks</div><div class="col-7">{{ $location->remarks ?: ($location->description ?: '-') }}</div>
                                <div class="col-5 text-muted">Status</div><div class="col-7"><x-status-badge :status="$location->status" /></div>
                                @if($location->deactivation_reason)
                                    <div class="col-5 text-muted">Deactivation Reason</div><div class="col-7 text-danger">{{ $location->deactivation_reason }}</div>
                                @endif
                                <div class="col-5 text-muted">Created By</div><div class="col-7">{{ $location->createdByUser?->name ?? 'System' }}</div>
                                <div class="col-5 text-muted">Created Date</div><div class="col-7">{{ $location->created_at?->format('d-m-Y H:i') ?? '-' }}</div>
                                <div class="col-5 text-muted">Modified By</div><div class="col-7">{{ $location->updatedByUser?->name ?? '-' }}</div>
                                <div class="col-5 text-muted">Modified Date</div><div class="col-7">{{ $location->updated_at?->format('d-m-Y H:i') ?? '-' }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card card-sattva h-100">
                            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Occupancy & Status Action</h6></div>
                            <div class="card-sattva-body small">
                                <div class="mb-3 row g-2">
                                    <div class="col-6 text-muted">Inventory Storage Allowed</div>
                                    <div class="col-6 fw-semibold">{{ $location->is_inventory_storage ? 'Yes' : 'No' }}</div>
                                    <div class="col-6 text-muted">Inventory Status</div>
                                    <div class="col-6">
                                        <span class="badge bg-info-subtle text-info-emphasis">{{ $occupancy['status'] }}</span>
                                        @if($occupancy['percentage'] !== null)
                                            <span class="text-muted ms-1">({{ $occupancy['percentage'] }}%)</span>
                                        @endif
                                    </div>
                                    <div class="col-6 text-muted">Current Occupancy</div>
                                    <div class="col-6 fw-semibold">{{ number_format($occupancy['qty'], 4) }} ({{ $occupancy['lot_count'] }} lot(s))</div>
                                    <div class="col-6 text-muted">Configured Capacity</div>
                                    <div class="col-6">{{ $location->capacity !== null ? (float) $location->capacity . ' ' . ($location->capacityUom?->uom_code ?? $location->capacityUom?->code ?? '') : 'Not Configured' }}</div>
                                </div>

                                @if(!empty($pendingDependencies))
                                    <div class="alert alert-warning py-2 px-3 small mb-3">
                                        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i> Pending Dependencies</div>
                                        <ul class="mb-0 ps-3">
                                            @foreach($pendingDependencies as $dep)
                                                <li>{{ $dep }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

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
                            <thead class="table-light">
                                <tr>
                                    <th>Child Location Code</th>
                                    <th>Child Location Name</th>
                                    <th>Location Type</th>
                                    <th class="text-center">Inventory Storage Allowed</th>
                                    <th class="text-center">Children</th>
                                    <th>Status</th>
                                    <th>Inventory Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($children as $child)
                                    @php
                                        $childQty = (float) ($childStockByLoc[$child->id] ?? 0);
                                        $childInvStatus = $child->inventoryStatusLabel($childQty);
                                        $childInvBadge = match ($childInvStatus) {
                                            'Full' => 'bg-danger-subtle text-danger-emphasis',
                                            'Partially Occupied' => 'bg-info-subtle text-info-emphasis',
                                            'Occupied' => 'bg-primary-subtle text-primary-emphasis',
                                            'Empty' => 'bg-light text-muted border',
                                            default => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="fw-semibold">{{ $child->location_code }}</td>
                                        <td>{{ $child->name }}</td>
                                        <td>{{ $child->locationType?->name ?? '-' }}</td>
                                        <td class="text-center">
                                            <span class="badge {{ $child->is_inventory_storage ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted border' }}">
                                                {{ $child->is_inventory_storage ? 'Yes' : 'No' }}
                                            </span>
                                        </td>
                                        <td class="text-center">{{ $child->children_count }}</td>
                                        <td><x-status-badge :status="$child->status" /></td>
                                        <td><span class="badge {{ $childInvBadge }}">{{ $childInvStatus }}</span></td>
                                        <td class="text-end"><a href="{{ route('masters.locations.show', $child) }}" class="btn btn-sm btn-outline-secondary">Open</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center py-3 text-muted">No child locations under this node.</td></tr>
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
                            <thead class="table-light">
                                <tr>
                                    <th>Material Code</th>
                                    <th>Material Name</th>
                                    <th>Category</th>
                                    <th>Lot Number</th>
                                    <th>Supplier / Source</th>
                                    <th>GRN / Source Ref</th>
                                    <th>Received Date</th>
                                    <th>Expiry Date</th>
                                    <th class="text-end">Physical Qty</th>
                                    <th class="text-end">Reserved Qty</th>
                                    <th class="text-end">Available Qty</th>
                                    <th>UOM</th>
                                    <th>QC Status</th>
                                    <th>Lot Status</th>
                                    <th>Last Transaction</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($lots as $lot)
                                    @php
                                        $bal = $balancesByLot->get($lot->id);
                                        $physQty = $bal
                                            ? (float) $bal->physical_quantity
                                            : (((float) $lot->available_qty + (float) $lot->reserved_qty) > 0
                                                ? ((float) $lot->available_qty + (float) $lot->reserved_qty)
                                                : max(0.0, (float) $lot->received_qty - (float) $lot->consumed_qty));
                                        $itemCode = $lot->material?->material_code ?? $lot->product?->product_code ?? '-';
                                        $itemName = $lot->material?->name ?? $lot->product?->name ?? '-';
                                        $itemCat = $lot->material?->category?->name ?? $lot->product?->category?->name ?? '-';
                                        $uomCode = $lot->material?->baseUom?->uom_code ?? $lot->material?->baseUom?->code ?? $lot->product?->baseUom?->uom_code ?? $lot->product?->baseUom?->code ?? '-';
                                        $sourceRef = $lot->grn?->grn_number ?? ($lot->source_type === 'OPENING_STOCK' ? 'Opening Stock' : ($lot->source_type ?? '-'));
                                        $lastTx = $lastTxByLot->get($lot->id);
                                        $lastTxFormatted = $lastTx ? \Carbon\Carbon::parse($lastTx)->format('d-m-Y H:i') : ($bal?->updated_at?->format('d-m-Y H:i') ?? $lot->updated_at?->format('d-m-Y H:i') ?? '-');
                                    @endphp
                                    <tr>
                                        <td class="small fw-semibold">{{ $itemCode }}</td>
                                        <td class="small">{{ $itemName }}</td>
                                        <td class="small text-muted">{{ $itemCat }}</td>
                                        <td class="fw-semibold small"><code>{{ $lot->lot_number }}</code></td>
                                        <td class="small">{{ $lot->supplier?->name ?? $lot->source_type ?? '-' }}</td>
                                        <td class="small">{{ $sourceRef }}</td>
                                        <td class="small text-nowrap">{{ $lot->created_at?->format('d-m-Y') ?? '-' }}</td>
                                        <td class="small text-nowrap">{{ $lot->expiry_date?->format('d-m-Y') ?? '-' }}</td>
                                        <td class="text-end fw-semibold">{{ round($physQty, 4) }}</td>
                                        <td class="text-end text-warning">{{ (float) $lot->reserved_qty }}</td>
                                        <td class="text-end text-success fw-semibold">{{ (float) $lot->available_qty }}</td>
                                        <td class="small">{{ $uomCode }}</td>
                                        <td class="small">{{ $lot->qc_status }}</td>
                                        <td class="small">{{ $lot->status }}</td>
                                        <td class="small text-nowrap">{{ $lastTxFormatted }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="15" class="text-center py-3 text-muted">Location is currently empty.</td></tr>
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
                            <thead class="table-light">
                                <tr>
                                    <th>Date &amp; Time</th>
                                    <th>Activity</th>
                                    <th>Field</th>
                                    <th>Previous Value</th>
                                    <th>Updated Value</th>
                                    <th>Modified By</th>
                                    <th>Reference ID</th>
                                    <th>Remarks / Reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($location->audits as $a)
                                    <tr>
                                        <td class="small text-nowrap">{{ $a->modified_at?->format('d-m-Y H:i') }}</td>
                                        <td class="fw-semibold small">{{ $a->action_type }}</td>
                                        <td class="small text-muted">{{ $a->field_name ?? '-' }}</td>
                                        <td class="small text-muted">{{ $a->previous_value ?? '-' }}</td>
                                        <td class="small">{{ $a->updated_value ?? '-' }}</td>
                                        <td class="small">{{ $a->modifiedByUser?->name ?? 'System' }}</td>
                                        <td class="small"><code>{{ $a->reference_id ?? '-' }}</code></td>
                                        <td class="small">{{ $a->reason ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center py-3 text-muted">No audit records yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
