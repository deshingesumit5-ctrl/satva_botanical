@extends('layouts.app')
@section('title', 'Inventory Location Mapping')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">Inventory Location Mapping</h2>
                <p class="page-subtitle">Central warehouse, storage location, material, and lot-wise physical, reserved & available stock mapping.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('inventory.transfers.create') }}" class="btn btn-primary-sattva">
                    <i class="bi bi-arrow-left-right me-1"></i> Stock Transfer
                </a>
                <a href="{{ route('inventory.stock.ledger') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-journal-text me-1"></i> Stock Ledger
                </a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="card card-sattva p-3 border-start border-4 border-primary"><div class="text-muted small">Total Physical Stock</div><div class="fs-4 fw-bold">{{ number_format($summaryTotals['physical'], 3) }}</div></div></div>
            <div class="col-md-4"><div class="card card-sattva p-3 border-start border-4 border-warning"><div class="text-muted small">Total Reserved Stock</div><div class="fs-4 fw-bold text-warning">{{ number_format($summaryTotals['reserved'], 3) }}</div></div></div>
            <div class="col-md-4"><div class="card card-sattva p-3 border-start border-4 border-success"><div class="text-muted small">Total Available Stock</div><div class="fs-4 fw-bold text-success">{{ number_format($summaryTotals['available'], 3) }}</div></div></div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('inventory.location-mapping.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-2">
                        <select name="warehouse_id" class="form-select">
                            <option value="">All Warehouses</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (string) request('warehouse_id') === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="storage_location_id" class="form-select" data-searchable="1">
                            <option value="">All Locations</option>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}" {{ (string) request('storage_location_id') === (string) $loc->id ? 'selected' : '' }}>{{ $loc->location_code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="material_id" class="form-select" data-searchable="1">
                            <option value="">All Materials</option>
                            @foreach($materials as $m)
                                <option value="{{ $m->id }}" {{ (string) request('material_id') === (string) $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="text" name="lot_number" value="{{ request('lot_number') }}" class="form-control" placeholder="Lot No...">
                    </div>
                    <div class="col-md-2">
                        <select name="qc_status" class="form-select">
                            <option value="">All QC Status</option>
                            @foreach(['QC Approved', 'QC Pending', 'QC Hold', 'QC Rejected'] as $qc)
                                <option value="{{ $qc }}" {{ request('qc_status') === $qc ? 'selected' : '' }}>{{ $qc }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('inventory.location-mapping.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabBalances" type="button">Location Balances ({{ $balances->total() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabReservations" type="button">Active Reservations ({{ $reservations->count() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTransactions" type="button">Transaction Engine Log ({{ $transactions->count() }})</button></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="tabBalances">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Warehouse</th>
                                    <th>Storage Location</th>
                                    <th>Material / Product</th>
                                    <th>Lot Number</th>
                                    <th>UOM</th>
                                    <th>QC Status</th>
                                    <th class="text-end">Physical</th>
                                    <th class="text-end">Reserved</th>
                                    <th class="text-end">Available</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($balances as $b)
                                    @php
                                        $uom = $b->material?->baseUom?->uom_code ?? $b->material?->baseUom?->code ?? $b->product?->baseUom?->uom_code ?? $b->product?->baseUom?->code ?? '-';
                                        $qcBadge = $b->qc_status === 'QC Approved' ? 'bg-success-subtle text-success-emphasis'
                                            : ($b->qc_status === 'QC Pending' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger-emphasis');
                                    @endphp
                                    <tr>
                                        <td class="small fw-semibold">{{ $b->warehouse?->name ?? '-' }}</td>
                                        <td class="small">
                                            @if($b->storageLocation)
                                                <a href="{{ route('masters.locations.show', $b->storageLocation) }}" class="text-decoration-none fw-semibold">{{ $b->storageLocation->location_code }}</a>
                                            @else
                                                <span class="text-muted">Warehouse Level</span>
                                            @endif
                                        </td>
                                        <td class="small">{{ $b->material?->name ?? $b->product?->name ?? '-' }}</td>
                                        <td class="small"><code>{{ $b->stockLot?->lot_number ?? '-' }}</code></td>
                                        <td class="small">{{ $uom }}</td>
                                        <td><span class="badge {{ $qcBadge }}">{{ $b->qc_status }}</span></td>
                                        <td class="text-end fw-semibold">{{ (float) $b->physical_quantity }}</td>
                                        <td class="text-end text-warning fw-semibold">{{ (float) $b->reserved_quantity }}</td>
                                        <td class="text-end text-success fw-bold">{{ (float) $b->available_quantity }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="text-center py-4 text-muted">No inventory location balances recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($balances->hasPages())
                        <div class="p-3 border-top">{{ $balances->links() }}</div>
                    @endif
                </div>
            </div>

            <div class="tab-pane fade" id="tabReservations">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Reservation</th><th>Source</th><th>Item</th><th>Lot</th><th>Location</th><th class="text-end">Reserved</th><th class="text-end">Remaining</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                            <tbody>
                                @forelse($reservations as $r)
                                    <tr>
                                        <td class="fw-semibold">{{ $r->reservation_code }}</td>
                                        <td class="small">{{ $r->source_type }} {{ $r->source_document_no ? '(' . $r->source_document_no . ')' : '' }}</td>
                                        <td class="small">{{ $r->material?->name ?? '-' }}</td>
                                        <td class="small">{{ $r->stockLot?->lot_number }}</td>
                                        <td class="small">{{ $r->storageLocation?->location_code ?? $r->warehouse?->name }}</td>
                                        <td class="text-end">{{ (float) $r->reserved_quantity }}</td>
                                        <td class="text-end fw-semibold">{{ $r->remaining_reserved }}</td>
                                        <td><span class="badge bg-info-subtle text-info-emphasis">{{ $r->status }}</span></td>
                                        <td class="text-end">
                                            <form action="{{ route('inventory.location-mapping.release-reservation', $r) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Release</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="text-center py-3 text-muted">No active reservations.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tabTransactions">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Tx No</th><th>Source</th><th>Warehouse</th><th>Date</th><th>Status</th><th>Remarks</th><th class="text-end">Reverse</th></tr></thead>
                            <tbody>
                                @forelse($transactions as $tx)
                                    <tr>
                                        <td class="fw-semibold small">{{ $tx->transaction_number }}</td>
                                        <td class="small"><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $tx->transaction_source_type }}</span></td>
                                        <td class="small">{{ $tx->warehouse?->name ?? '-' }}</td>
                                        <td class="small">{{ $tx->transaction_date?->format('d-m-Y H:i') }}</td>
                                        <td class="small"><span class="badge {{ $tx->status === 'Posted' ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">{{ $tx->status }}</span></td>
                                        <td class="small">{{ $tx->remarks ?? '-' }}</td>
                                        <td class="text-end">
                                            @if($tx->status === 'Posted' && $tx->transaction_source_type !== 'STOCK_REVERSAL')
                                                <form action="{{ route('inventory.location-mapping.reverse-transaction', $tx) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="reason" value="Authorized manual reversal">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Reverse</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center py-3 text-muted">No posted engine transactions yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
