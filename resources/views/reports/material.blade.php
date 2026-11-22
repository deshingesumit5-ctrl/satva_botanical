@extends('layouts.app')
@section('title', 'Material Stock & Consumption Report')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Material Stock & Consumption Report</h2>
            <p class="page-subtitle">Trace material inventories, category stock subtotals, and batch consumption.</p>
        </div>
        <a href="{{ route('reports.material.export', request()->query()) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download me-1"></i> Export CSV
        </a>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('reports.material') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <select name="category_id" class="form-select">
                        <option value="">All Categories</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ (string) request('category_id') === (string) $cat->id ? 'selected' : '' }}>
                                {{ $cat->full_path }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <select name="material_id" class="form-select">
                        <option value="">All Materials</option>
                        @foreach($materials as $m)
                            <option value="{{ $m->id }}" {{ request('material_id') == $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="warehouse_id" class="form-select">
                        <option value="">All Warehouses</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ request('warehouse_id') == $wh->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                    <a href="{{ route('reports.material') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card card-sattva h-100">
                <div class="card-header bg-white py-2 fw-bold">Stock Subtotals by Category</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Category</th>
                                <th class="text-end">Lots</th>
                                <th class="text-end">Initial Qty</th>
                                <th class="text-end">Available Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($categorySubtotals as $sub)
                                <tr>
                                    <td class="fw-semibold">{{ $sub['category_name'] }}</td>
                                    <td class="text-end">{{ $sub['lot_count'] }}</td>
                                    <td class="text-end">{{ number_format($sub['initial_qty'], 3) }}</td>
                                    <td class="text-end fw-bold text-success">{{ number_format($sub['available_qty'], 3) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-3">No stock data</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card card-sattva h-100">
                <div class="card-header bg-white py-2 fw-bold">Consumption Subtotals by Category</div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Category</th>
                                <th class="text-end">Entries</th>
                                <th class="text-end">Total Consumed Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($consumptionSubtotals as $cSub)
                                <tr>
                                    <td class="fw-semibold">{{ $cSub['category_name'] }}</td>
                                    <td class="text-end">{{ $cSub['entries'] }}</td>
                                    <td class="text-end fw-bold text-primary">{{ number_format($cSub['consumed_qty'], 3) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted py-3">No consumption records</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-responsive-cards">
                <thead class="table-light">
                    <tr>
                        <th width="60">#</th>
                        <th>Lot Number</th>
                        <th>Category</th>
                        <th>Material</th>
                        <th>Warehouse</th>
                        <th>Received Qty</th>
                        <th>Current Available</th>
                        <th>Expiry Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($lots as $idx => $lot)
                    <tr>
                        <td data-label="#">{{ $lots->firstItem() + $idx }}</td>
                        <td data-label="Lot Number" class="fw-bold font-monospace text-success">{{ $lot->lot_number }}</td>
                        <td data-label="Category" class="small">{{ $lot->material?->category?->full_path ?? '-' }}</td>
                        <td data-label="Material" class="fw-semibold text-dark">{{ $lot->material->name ?? '-' }}</td>
                        <td data-label="Warehouse">{{ $lot->warehouse->name ?? '-' }}</td>
                        <td data-label="Received Qty">{{ $lot->initial_quantity }} {{ $lot->material?->baseUom?->uom_code ?? '' }}</td>
                        <td data-label="Current Available" class="fw-bold">{{ $lot->current_quantity }} {{ $lot->material?->baseUom?->uom_code ?? '' }}</td>
                        <td data-label="Expiry Date">{{ $lot->expiry_date ? \Carbon\Carbon::parse($lot->expiry_date)->format('d-m-Y') : '-' }}</td>
                        <td data-label="Status"><span class="badge-status badge-status-{{ strtolower($lot->status) }}">{{ $lot->status }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center py-4 text-muted">No material stock lots found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($lots->hasPages())
            <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                <span class="text-muted small">Showing {{ $lots->firstItem() }} to {{ $lots->lastItem() }} of {{ $lots->total() }}</span>
                {{ $lots->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
