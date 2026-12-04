@extends('layouts.app')
@section('title', 'Material: ' . $material->name)
@section('content')
@php
    $uomCode = $material->baseUom->uom_code ?? '';
    $mStatus = $material->material_status ?? ($material->status === 'Active' ? 'Finalized' : 'Inactive');
    $initStock = $material->initialStock;
@endphp
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="page-title mb-0">{{ $material->name }}</h2>
                <span class="badge-status badge-status-{{ $mStatus === 'Finalized' ? 'active' : ($mStatus === 'Draft' ? 'pending' : 'inactive') }}">{{ $mStatus }}</span>
            </div>
            <p class="page-subtitle">Material ID: #{{ $material->id }} | Code: {{ $material->material_code }} | Physical Type: {{ $material->material_type }}</p>
        </div>
        <div class="d-flex gap-2">
            @if($mStatus === 'Draft')
                <form action="{{ route('masters.materials.finalize', $material) }}" method="POST" class="d-inline">
                    @csrf
                    <button type="button" class="btn btn-success"
                        onclick="confirmAction('Finalize material {{ addslashes($material->name) }} and post initial stock if configured?', this.closest('form'))">
                        <i class="bi bi-check2-circle me-1"></i> Finalize
                    </button>
                </form>
            @endif
            <a href="{{ route('masters.materials.edit', $material) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <!-- 16.1 Basic Information -->
            <div class="card card-sattva mb-4">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Basic &amp; GST Information</h6></div>
                <div class="card-sattva-body">
                    <div class="row g-3">
                        <div class="col-md-4"><label class="text-muted small">Material ID / Code</label><div class="fw-semibold">#{{ $material->id }} / {{ $material->material_code }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Category</label><div class="fw-semibold">{{ $material->category ? $material->category->full_path : ($material->material_category ?? '-') }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">Fixed UOM</label><div class="fw-semibold">{{ $material->baseUom ? $material->baseUom->display_label : '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">HSN Code</label><div class="fw-semibold">{{ $material->hsn_code ?: '-' }}</div></div>
                        <div class="col-md-4"><label class="text-muted small">GST Applicable / Rate</label><div class="fw-semibold">{{ $material->gst_applicable ? ($material->gst_rate . '%') : 'No' }}@if($material->cess_applicable) (Cess: {{ $material->cess_rate }}%)@endif</div></div>
                        <div class="col-md-4"><label class="text-muted small">GST Effective From</label><div class="fw-semibold">{{ $material->gst_effective_from?->format('d-m-Y') ?? '-' }}</div></div>
                        <div class="col-md-6"><label class="text-muted small">Description</label><div>{{ $material->description ?: '-' }}</div></div>
                        <div class="col-md-6"><label class="text-muted small">Specification</label><div>{{ $material->specification ?: '-' }}</div></div>
                    </div>
                </div>
            </div>

            <!-- 16.2 Usage & Stock Configuration -->
            <div class="card card-sattva mb-4">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Usage &amp; Stock Configuration</h6></div>
                <div class="card-sattva-body">
                    <div class="row g-2 mb-3">
                        @foreach([
                            'Purchase Applicable' => $material->purchase_applicable,
                            'Production Consumption' => $material->production_consumption_applicable,
                            'Production Output' => $material->production_output_applicable,
                            'Inventory Applicable' => $material->inventory_applicable,
                            'Sales Applicable' => $material->sales_applicable,
                            'Reusable / Recoverable' => $material->reusable_recoverable,
                            'QC Applicable' => $material->qc_required,
                            'Lot Tracking Mandatory' => $material->lot_tracking,
                        ] as $lbl => $val)
                            <div class="col-md-3 col-6">
                                <div class="border rounded p-2 d-flex justify-content-between align-items-center small">
                                    <span>{{ $lbl }}</span>
                                    <span class="badge {{ $val ? 'bg-success-subtle text-success' : 'bg-light text-muted' }}">{{ $val ? 'Yes' : 'No' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3"><label class="text-muted small">Min Stock</label><div class="fw-semibold">{{ $material->min_stock ?? 0 }} {{ $uomCode }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Reorder Level</label><div class="fw-semibold">{{ $material->reorder_level ?? 0 }} {{ $uomCode }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Max Stock Level</label><div class="fw-semibold">{{ $material->max_stock_level !== null ? $material->max_stock_level . ' ' . $uomCode : '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Shelf Life</label><div class="fw-semibold">{{ $material->shelf_life_applicable ? ($material->shelf_life_days . ' Days') : 'N/A' }}</div></div>
                        <div class="col-12"><label class="text-muted small">Storage Instructions</label><div>{{ $material->storage_condition ?: '-' }}</div></div>
                        <div class="col-12">
                            <label class="text-muted small">Eligible / Allowed Warehouses</label>
                            <div>
                                @if($material->warehouses->isNotEmpty())
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        @foreach($material->warehouses as $ewh)
                                            <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">{{ $ewh->code }} - {{ $ewh->name }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-muted">All Active Warehouses Allowed</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 16.4 Initial Stock Information -->
            <div class="card card-sattva mb-4">
                <div class="card-sattva-header d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold">Initial Stock Configuration &amp; Posting</h6>
                    <span class="badge bg-light text-dark border">{{ $initStock?->posting_status ?? 'Not Configured' }}</span>
                </div>
                <div class="card-sattva-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3"><label class="text-muted small">Initial Stock Available</label><div class="fw-semibold">{{ $material->initial_stock_available ? 'Yes' : 'No' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Initial Stock Date</label><div class="fw-semibold">{{ $initStock?->initial_stock_date?->format('d-m-Y') ?? '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Total Initial Qty</label><div class="fw-semibold">{{ $initStock ? (float) $initStock->total_initial_quantity . ' ' . $uomCode : '-' }}</div></div>
                        <div class="col-md-3"><label class="text-muted small">Posting Reference</label><div class="fw-semibold small">{{ $initStock?->inventory_transaction_reference ?: ($material->initial_stock_posted ? 'OPENING_STOCK' : '-') }}</div></div>
                    </div>
                    <div class="row g-2 mb-3 small text-muted">
                        <div class="col-md-4"><strong>Source Type:</strong> {{ $initStock ? 'OPENING_STOCK' : '-' }}</div>
                        <div class="col-md-4"><strong>Posting Status:</strong> {{ $initStock?->posting_status ?? '-' }}</div>
                        <div class="col-md-4"><strong>Finalized By / At:</strong> {{ $material->finalizedByUser?->name ?? '-' }} {{ $material->finalized_at ? '(' . $material->finalized_at->format('d-m-Y H:i') . ')' : '' }}</div>
                    </div>
                    @if($initStock && $initStock->details->count())
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Lot No</th><th>Warehouse</th><th>Location</th><th>Qty</th><th>QC Status</th><th>Expiry</th></tr></thead>
                                <tbody>
                                    @foreach($initStock->details as $d)
                                        <tr>
                                            <td class="fw-semibold">{{ $d->lot_number ?: '-' }}</td>
                                            <td>{{ $d->warehouse?->name ?? '-' }}</td>
                                            <td>{{ $d->storageLocation ? ($d->storageLocation->location_code . ' - ' . $d->storageLocation->name) : 'Warehouse-level' }}</td>
                                            <td>{{ (float) $d->quantity }} {{ $uomCode }}</td>
                                            <td>{{ $d->qc_status ?: '-' }}</td>
                                            <td>{{ $d->expiry_date?->format('d-m-Y') ?? '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <!-- 16.5 Current Inventory Summary -->
            <div class="card card-sattva mb-4">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Current Inventory Summary</h6></div>
                <div class="card-sattva-body">
                    <div class="row g-2 text-center mb-3">
                        <div class="col-4"><div class="p-2 bg-light rounded border"><div class="small text-muted">Physical</div><div class="fw-bold text-dark">{{ $physicalStock }}</div></div></div>
                        <div class="col-4"><div class="p-2 bg-light rounded border"><div class="small text-muted">Reserved</div><div class="fw-bold text-warning-emphasis">{{ $reservedStock }}</div></div></div>
                        <div class="col-4"><div class="p-2 bg-success-subtle rounded border border-success-subtle"><div class="small text-success">Available</div><div class="fw-bold text-success">{{ $availableStock }}</div></div></div>
                    </div>
                    <div class="small mb-3">
                        <div class="d-flex justify-content-between py-1 border-bottom"><span>QC Pending</span><strong>{{ $qcPendingStock }} {{ $uomCode }}</strong></div>
                        <div class="d-flex justify-content-between py-1 border-bottom"><span>QC Hold</span><strong>{{ $qcHoldStock }} {{ $uomCode }}</strong></div>
                        <div class="d-flex justify-content-between py-1 border-bottom"><span>QC Rejected</span><strong>{{ $qcRejectedStock }} {{ $uomCode }}</strong></div>
                        <div class="d-flex justify-content-between py-1"><span>Expired Stock</span><strong>{{ $expiredStock }} {{ $uomCode }}</strong></div>
                    </div>
                    @if($warehouseSummary->count())
                        <h6 class="small fw-bold text-muted text-uppercase mb-2">Warehouse-wise Stock</h6>
                        @foreach($warehouseSummary as $ws)
                            <div class="d-flex justify-content-between small py-1 border-bottom">
                                <span>{{ $ws['warehouse_name'] }}</span>
                                <span class="fw-semibold">{{ $ws['available'] }} / {{ $ws['physical'] }} {{ $uomCode }}</span>
                            </div>
                        @endforeach
                    @endif
                    <a href="{{ route('inventory.stock.lots', ['search' => $material->name]) }}" class="btn btn-outline-secondary btn-sm w-100 mt-3">View Lot Inventory</a>
                </div>
            </div>

            <!-- Audit History -->
            <div class="card card-sattva">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Audit History</h6></div>
                <div class="card-sattva-body p-0">
                    <div class="table-responsive" style="max-height: 280px;">
                        <table class="table table-sm mb-0 small">
                            <thead class="table-light"><tr><th>Action</th><th>By</th><th>At</th></tr></thead>
                            <tbody>
                                @forelse($material->auditLogs as $log)
                                    <tr>
                                        <td>
                                            <strong>{{ $log->action_type }}</strong>
                                            @if($log->field_name)<div class="text-muted">{{ $log->field_name }}: {{ $log->old_value }} &rarr; {{ $log->new_value }}</div>@endif
                                        </td>
                                        <td>{{ $log->performedByUser?->name ?? 'System' }}</td>
                                        <td>{{ $log->performed_at?->format('d-m-Y H:i') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted py-3">No audit logs recorded.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
