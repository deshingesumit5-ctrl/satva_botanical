@extends('layouts.app')
@section('title', 'Initial Stock Posting Report')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Initial Stock Posting Report</h2>
            <p class="page-subtitle">Posted OPENING_STOCK allocations created through Material Master finalization.</p>
        </div>
        <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back to Materials</a>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('masters.materials.initial-stock-report') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search material code, name, lot number..."></div>
                <div class="col-md-4">
                    <select name="warehouse_id" class="form-select">
                        <option value="">All Warehouses</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ (string) request('warehouse_id') === (string) $wh->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                    <a href="{{ route('masters.materials.initial-stock-report') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Material Code</th>
                        <th>Material Name</th>
                        <th>Initial Stock Date</th>
                        <th>Lot Number</th>
                        <th>Warehouse</th>
                        <th>Storage Location</th>
                        <th>Qty &amp; UOM</th>
                        <th>QC Status</th>
                        <th>Posting Ref</th>
                        <th>Finalized By / At</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php $mat = $row->initialStock?->material; @endphp
                        <tr>
                            <td class="fw-bold text-success">{{ $mat?->material_code ?? '-' }}</td>
                            <td class="fw-semibold">{{ $mat?->name ?? '-' }}</td>
                            <td>{{ $row->initialStock?->initial_stock_date?->format('d-m-Y') ?? '-' }}</td>
                            <td>
                                <span class="font-monospace fw-semibold">{{ $row->lot_number ?: '-' }}</span>
                                @if($row->external_lot_number)<small class="d-block text-muted">Ext: {{ $row->external_lot_number }}</small>@endif
                            </td>
                            <td>{{ $row->warehouse?->name ?? '-' }}</td>
                            <td>{{ $row->storageLocation ? ($row->storageLocation->location_code . ' - ' . $row->storageLocation->name) : 'Warehouse-level' }}</td>
                            <td class="fw-semibold">{{ (float) $row->quantity }} {{ $mat?->baseUom?->uom_code ?? '' }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $row->qc_status ?: '-' }}</span></td>
                            <td class="small font-monospace">{{ $row->initialStock?->inventory_transaction_reference ?? '-' }}</td>
                            <td class="small">{{ $mat?->finalizedByUser?->name ?? '-' }}<div class="text-muted">{{ $mat?->finalized_at?->format('d-m-Y H:i') ?? '' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center py-4 text-muted">No posted Initial Stock records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
            <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                <span class="text-muted small">Showing {{ $rows->firstItem() }} to {{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                {{ $rows->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
