@extends('layouts.app')
@section('title', 'Inventory Location Mapping')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">Inventory Location Mapping</h2>
                <p class="page-subtitle">Central warehouse, storage location, material, and lot-wise physical, reserved & available stock mapping.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#reserveStockModal" data-action="add">
                    <i class="bi bi-bookmark-plus me-1"></i> Reserve Stock
                </button>
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#fifoSuggestionsModal">
                    <i class="bi bi-sort-numeric-down me-1"></i> FIFO / FEFO Suggestions
                </button>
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
                <form action="{{ route('inventory.location-mapping.index') }}" method="GET" id="locationMappingFilterForm"
                    data-locations-url="{{ route('inventory.location-mapping.locations') }}"
                    class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Warehouse</label>
                        <x-multi-warehouse-picker
                            name="warehouse_ids"
                            id="filterWarehousePicker"
                            size="sm"
                            :warehouses="$warehouses"
                            :selected="$selectedWarehouseIds ?? []"
                            placeholder="All Warehouses"
                        />
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Storage Location</label>
                        <select name="storage_location_id" id="filterLocationSelect" class="form-select form-select-sm" data-searchable="1">
                            <option value="">All Locations</option>
                            @foreach($locations as $loc)
                                <option value="{{ $loc->id }}" {{ (string) request('storage_location_id') === (string) $loc->id ? 'selected' : '' }}>{{ $loc->location_code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Material</label>
                        <select name="material_id" class="form-select form-select-sm" data-searchable="1">
                            <option value="">All Materials</option>
                            @foreach($materials as $m)
                                <option value="{{ $m->id }}" {{ (string) request('material_id') === (string) $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Material Category</label>
                        <select name="category_id" class="form-select form-select-sm">
                            <option value="">All Categories</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" {{ (string) request('category_id') === (string) $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Lot Number</label>
                        <input type="text" name="lot_number" value="{{ request('lot_number') }}" class="form-control form-control-sm" placeholder="Lot No...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">QC Status</label>
                        <select name="qc_status" class="form-select form-select-sm">
                            <option value="">All QC Status</option>
                            @foreach(['QC Approved', 'QC Pending', 'QC Hold', 'QC Rejected', 'Released'] as $qc)
                                <option value="{{ $qc }}" {{ request('qc_status') === $qc ? 'selected' : '' }}>{{ $qc }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Lot Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Lot Status</option>
                            @foreach(['Active', 'Exhausted', 'Blocked', 'Expired'] as $ls)
                                <option value="{{ $ls }}" {{ request('status') === $ls ? 'selected' : '' }}>{{ $ls }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Stock Availability</label>
                        <select name="availability" class="form-select form-select-sm">
                            <option value="">All Stock</option>
                            <option value="available" {{ request('availability') === 'available' ? 'selected' : '' }}>Available &gt; 0</option>
                            <option value="reserved" {{ request('availability') === 'reserved' ? 'selected' : '' }}>Reserved &gt; 0</option>
                            <option value="empty" {{ request('availability') === 'empty' ? 'selected' : '' }}>Empty / Zero</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Transaction Source</label>
                        <select name="transaction_source" class="form-select form-select-sm" data-searchable="1">
                            <option value="">All Tx Sources</option>
                            @foreach($transactionSources as $src)
                                <option value="{{ $src }}" {{ request('transaction_source') === $src ? 'selected' : '' }}>{{ $src }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Tx Date From</label>
                        <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Tx Date To</label>
                        <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter btn-sm flex-grow-1">Filter</button>
                        <a href="{{ route('inventory.location-mapping.index') }}" id="locationMappingResetBtn" class="btn btn-outline-secondary btn-sm">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <ul class="nav nav-tabs mb-3" id="locationMappingTabs" role="tablist">
            <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabBalances" type="button">Location Balances ({{ $balances->total() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabReservations" type="button">Active Reservations ({{ $reservations->count() }})</button></li>
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTransactions" type="button">Transaction Engine Log ({{ $transactions->count() }})</button></li>
        </ul>

        <div class="tab-content">
            {{-- Tab 1: Location Balances (Section 8.3) --}}
            <div class="tab-pane fade show active" id="tabBalances">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Mapping ID</th>
                                    <th>Warehouse</th>
                                    <th>Storage Location</th>
                                    <th>Material Code</th>
                                    <th>Material / Product</th>
                                    <th>Lot Number</th>
                                    <th>Lot Status / Expiry</th>
                                    <th>UOM</th>
                                    <th>QC Status</th>
                                    <th class="text-end">Physical</th>
                                    <th class="text-end">Reserved</th>
                                    <th class="text-end">Available</th>
                                    <th>Last Transaction Ref</th>
                                    <th>Updated At</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($balances as $b)
                                    @php
                                        $uom = $b->material?->baseUom?->uom_code ?? $b->material?->baseUom?->code ?? $b->product?->baseUom?->uom_code ?? $b->product?->baseUom?->code ?? '-';
                                        $qcBadge = in_array($b->qc_status, ['QC Approved', 'Released', 'Approved'], true)
                                            ? 'bg-success-subtle text-success-emphasis'
                                            : ($b->qc_status === 'QC Pending' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger-emphasis');
                                        $lot = $b->stockLot;
                                        $isExpired = $lot?->expiry_date && $lot->expiry_date->lt(\Carbon\Carbon::today());
                                        $lotStatusLabel = $isExpired ? 'Expired' : ($lot?->status ?? '-');
                                        $lotStatusClass = $lotStatusLabel === 'Active'
                                            ? 'bg-success-subtle text-success-emphasis'
                                            : ($lotStatusLabel === 'Exhausted' ? 'bg-secondary-subtle text-secondary-emphasis' : 'bg-danger-subtle text-danger-emphasis');
                                    @endphp
                                    <tr>
                                        <td class="small font-monospace text-muted">MAP-{{ str_pad((string) $b->id, 5, '0', STR_PAD_LEFT) }}</td>
                                        <td class="small fw-semibold">{{ $b->warehouse?->name ?? '-' }}</td>
                                        <td class="small">
                                            @if($b->storageLocation)
                                                <a href="{{ route('masters.locations.show', $b->storageLocation) }}" class="text-decoration-none fw-semibold">{{ $b->storageLocation->location_code }}</a>
                                            @else
                                                <span class="text-muted">Warehouse Level</span>
                                            @endif
                                        </td>
                                        <td class="small"><code>{{ $b->material?->material_code ?? $b->product?->product_code ?? '-' }}</code></td>
                                        <td class="small">{{ $b->material?->name ?? $b->product?->name ?? '-' }}</td>
                                        <td class="small"><code>{{ $lot?->lot_number ?? '-' }}</code></td>
                                        <td class="small">
                                            <span class="badge {{ $lotStatusClass }}">{{ $lotStatusLabel }}</span>
                                            <div class="text-muted" style="font-size: 11px;">
                                                Exp: {{ $lot?->expiry_date ? $lot->expiry_date->format('d-m-Y') : 'N/A' }}
                                            </div>
                                        </td>
                                        <td class="small">{{ $uom }}</td>
                                        <td><span class="badge {{ $qcBadge }}">{{ $b->qc_status }}</span></td>
                                        <td class="text-end fw-semibold">{{ (float) $b->physical_quantity }}</td>
                                        <td class="text-end text-warning fw-semibold">{{ (float) $b->reserved_quantity }}</td>
                                        <td class="text-end text-success fw-bold">{{ (float) $b->available_quantity }}</td>
                                        <td class="small"><code>{{ $b->lastTransaction?->transaction_number ?? '-' }}</code></td>
                                        <td class="small text-muted text-nowrap">{{ $b->updated_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="14" class="text-center py-4 text-muted">No inventory location balances recorded yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($balances->hasPages())
                        <div class="p-3 border-top">{{ $balances->links() }}</div>
                    @endif
                </div>
            </div>

            {{-- Tab 2: Active Reservations (Section 15.1) --}}
            <div class="tab-pane fade" id="tabReservations">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Reservation</th>
                                    <th>Source</th>
                                    <th>Item</th>
                                    <th>Lot</th>
                                    <th>Warehouse</th>
                                    <th>Location</th>
                                    <th class="text-end">Reserved</th>
                                    <th class="text-end">Consumed</th>
                                    <th class="text-end">Released</th>
                                    <th class="text-end">Remaining</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($reservations as $r)
                                    @php
                                        $resUom = $r->material?->baseUom?->uom_code ?? $r->material?->baseUom?->code ?? $r->product?->baseUom?->uom_code ?? $r->product?->baseUom?->code ?? '';
                                    @endphp
                                    <tr>
                                        <td class="fw-semibold">{{ $r->reservation_code }}</td>
                                        <td class="small">{{ $r->source_type }}{{ $r->source_document_no ? ' (' . $r->source_document_no . ')' : '' }}</td>
                                        <td class="small">{{ $r->material?->name ?? $r->product?->name ?? '-' }}</td>
                                        <td class="small"><code>{{ $r->stockLot?->lot_number ?? '-' }}</code></td>
                                        <td class="small">{{ $r->warehouse?->name ?? '-' }}</td>
                                        <td class="small">{{ $r->storageLocation?->location_code ?? 'Warehouse Level' }}</td>
                                        <td class="text-end">{{ (float) $r->reserved_quantity }}</td>
                                        <td class="text-end text-muted">{{ (float) $r->consumed_quantity }}</td>
                                        <td class="text-end text-muted">{{ (float) $r->released_quantity }}</td>
                                        <td class="text-end fw-semibold text-success">{{ $r->remaining_reserved }}</td>
                                        <td><span class="badge bg-info-subtle text-info-emphasis">{{ $r->status }}</span></td>
                                        <td class="text-end">
                                            <button type="button"
                                                class="btn btn-sm btn-outline-warning btn-open-release-modal"
                                                data-action="edit"
                                                data-action-url="{{ route('inventory.location-mapping.release-reservation', $r) }}"
                                                data-reservation-code="{{ $r->reservation_code }}"
                                                data-item-name="{{ $r->material?->name ?? $r->product?->name ?? '-' }}"
                                                data-lot-number="{{ $r->stockLot?->lot_number ?? '-' }}"
                                                data-remaining="{{ $r->remaining_reserved }}"
                                                data-uom="{{ $resUom }}">
                                                Release
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="12" class="text-center py-3 text-muted">No active reservations.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Tab 3: Transaction Engine Log (Section 23.1) --}}
            <div class="tab-pane fade" id="tabTransactions">
                <div class="card card-sattva">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tx No</th>
                                    <th>Source</th>
                                    <th>Source Document</th>
                                    <th>Warehouse</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Posted By</th>
                                    <th>Posted At</th>
                                    <th>Remarks</th>
                                    <th class="text-end">Reverse</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($transactions as $tx)
                                    @php
                                        $srcDoc = $tx->source_document_type
                                            ? ($tx->source_document_type . ($tx->source_document_no ? ': ' . $tx->source_document_no : ($tx->source_document_id ? ' #' . $tx->source_document_id : '')))
                                            : ($tx->source_document_no ?? '-');
                                    @endphp
                                    <tr>
                                        <td class="fw-semibold small">{{ $tx->transaction_number }}</td>
                                        <td class="small"><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $tx->transaction_source_type }}</span></td>
                                        <td class="small">{{ $srcDoc }}</td>
                                        <td class="small">{{ $tx->warehouse?->name ?? '-' }}</td>
                                        <td class="small text-nowrap">{{ $tx->transaction_date?->format('d-m-Y H:i') ?? '-' }}</td>
                                        <td class="small"><span class="badge {{ $tx->status === 'Posted' ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">{{ $tx->status }}</span></td>
                                        <td class="small">{{ $tx->postedByUser?->name ?? $tx->createdByUser?->name ?? 'System' }}</td>
                                        <td class="small text-nowrap">{{ ($tx->posted_at ?? $tx->created_at)?->format('d-m-Y H:i') ?? '-' }}</td>
                                        <td class="small">{{ $tx->remarks ?? '-' }}</td>
                                        <td class="text-end">
                                            @if($tx->status === 'Posted' && $tx->transaction_source_type !== 'STOCK_REVERSAL')
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-danger btn-open-reverse-modal"
                                                    data-action="edit"
                                                    data-action-url="{{ route('inventory.location-mapping.reverse-transaction', $tx) }}"
                                                    data-tx-number="{{ $tx->transaction_number }}"
                                                    data-tx-source="{{ $tx->transaction_source_type }}"
                                                    data-tx-warehouse="{{ $tx->warehouse?->name ?? '-' }}">
                                                    Reverse
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="text-center py-3 text-muted">No posted engine transactions yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Reserve Stock Modal (Section 15.1) --}}
        <div class="modal fade sattva-form-modal" id="reserveStockModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg sattva-modal-lg">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold">Reserve Stock (Inventory Reservation)</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('inventory.location-mapping.reserve') }}" method="POST" id="reserveStockForm"
                        data-lots-url="{{ route('inventory.location-mapping.eligible-lots') }}"
                        data-fifo-url="{{ route('inventory.location-mapping.fifo-suggestions') }}"
                        class="sattva-ajax-form d-flex flex-column flex-grow-1 overflow-hidden">
                        @csrf
                        <div class="modal-body">
                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label required">Source Type</label>
                                    <select name="source_type" class="form-select" required>
                                        <option value="Production" {{ old('source_type') === 'Production' ? 'selected' : '' }}>Production</option>
                                        <option value="Sales" {{ old('source_type') === 'Sales' ? 'selected' : '' }}>Sales</option>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label">Source Document No</label>
                                    <input type="text" name="source_document_no" class="form-control" maxlength="80"
                                        value="{{ old('source_document_no') }}"
                                        placeholder="e.g. BATCH-26-001 or SO-26-001">
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-5">
                                    <label class="form-label">Warehouse (Filter)</label>
                                    <select id="reserveWhFilter" class="form-select">
                                        <option value="">All Warehouses</option>
                                        @foreach($warehouses as $w)
                                            <option value="{{ $w->id }}">{{ $w->code }} - {{ $w->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label">Material (Filter)</label>
                                    <div class="d-flex gap-2">
                                        <select id="reserveMaterialFilter" class="form-select" data-searchable="1">
                                            <option value="">All Materials</option>
                                            @foreach($materials as $m)
                                                <option value="{{ $m->id }}">{{ $m->material_code }} — {{ $m->name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button" id="reserveFifoSuggestBtn" class="btn btn-outline-success text-nowrap">
                                            <i class="bi bi-sort-numeric-down me-1"></i> FIFO / FEFO
                                        </button>
                                    </div>
                                </div>
                            </div>

                            {{-- Inline FIFO/FEFO Suggestions inside Reserve Modal --}}
                            <div id="reserveFifoBox" class="card border-success-subtle bg-light-subtle mb-3 d-none">
                                <div class="card-body p-2">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <span class="small fw-semibold text-success">FIFO / FEFO Suggested Lots</span>
                                        <div class="d-flex gap-2 align-items-center">
                                            <select id="reserveFifoMode" class="form-select form-select-sm" style="width: auto;" data-searchable="0">
                                                <option value="FEFO">FEFO</option>
                                                <option value="FIFO">FIFO</option>
                                            </select>
                                            <button type="button" id="reserveFifoCloseBtn" class="btn btn-sm btn-outline-secondary py-0 px-2">&times;</button>
                                        </div>
                                    </div>
                                    <div id="reserveFifoMsg" class="small text-muted mb-1"></div>
                                    <div class="table-responsive d-none" id="reserveFifoTableWrap">
                                        <table class="table table-sm table-bordered bg-white mb-0 align-middle">
                                            <thead class="table-light">
                                                <tr><th>Lot</th><th>Warehouse</th><th>Location</th><th class="text-end">Avail</th><th>Expiry</th><th class="text-end">Action</th></tr>
                                            </thead>
                                            <tbody id="reserveFifoBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label required">Available Stock Lot</label>
                                    <select name="stock_lot_id" id="reserveLotSelect" class="form-select" data-searchable="1" required>
                                        <option value="">Loading eligible lots...</option>
                                    </select>
                                    <small class="text-muted d-block mt-1" id="reserveLotInfo">Select a lot to inspect location, QC status & available quantity.</small>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label required">Reserved Quantity</label>
                                    <input type="number" step="0.0001" min="0.0001" name="quantity" id="reserveQtyInput"
                                        data-uom-qty class="form-control" required placeholder="0.0000">
                                    <small class="text-muted d-block mt-1" id="reserveQtyHint"></small>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary btn-cancel" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary-sattva btn-save">Create Reservation</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Release Reservation Modal (Partial or Full) --}}
        <div class="modal fade sattva-form-modal" id="releaseReservationModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sattva-modal-standard">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold">Release Reserved Stock</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="" method="POST" id="releaseReservationForm" class="sattva-ajax-form d-flex flex-column flex-grow-1 overflow-hidden">
                        @csrf
                        <div class="modal-body">
                            <div class="alert alert-light border small mb-3">
                                <div><strong>Reservation:</strong> <span id="releaseResCode">-</span></div>
                                <div><strong>Item / Lot:</strong> <span id="releaseItemLot">-</span></div>
                                <div><strong>Remaining Reserved:</strong> <span id="releaseRemainingDisplay" class="fw-bold text-success">-</span></div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label required">Release Quantity (Partial or Full)</label>
                                <input type="number" step="0.0001" min="0.0001" name="quantity" id="releaseQtyInput" class="form-control" required>
                                <small class="text-muted">Released quantity becomes immediately available in location balance.</small>
                            </div>
                            <div class="mb-0">
                                <label class="form-label required">Release Reason</label>
                                <textarea name="reason" id="releaseReasonInput" class="form-control" rows="2" maxlength="255" required
                                    placeholder="Enter mandatory reason for releasing reservation..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary btn-cancel" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-warning text-dark fw-semibold btn-save">Confirm Release</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Reverse Transaction Modal --}}
        <div class="modal fade sattva-form-modal" id="reverseTransactionModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable sattva-modal-standard">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold text-danger"><i class="bi bi-arrow-counterclockwise me-1"></i> Reverse Inventory Transaction</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="" method="POST" id="reverseTransactionForm" class="sattva-ajax-form d-flex flex-column flex-grow-1 overflow-hidden">
                        @csrf
                        <div class="modal-body">
                            <div class="alert alert-light border small mb-3">
                                <div><strong>Transaction No:</strong> <span id="reverseTxNo" class="font-monospace">-</span></div>
                                <div><strong>Source Type:</strong> <span id="reverseTxSource">-</span></div>
                                <div><strong>Warehouse:</strong> <span id="reverseTxWarehouse">-</span></div>
                            </div>
                            <div class="alert alert-warning small mb-3">
                                Reversing posts an immutable compensating <code>STOCK_REVERSAL</code> transaction and validates against negative inventory.
                            </div>
                            <div class="mb-0">
                                <label class="form-label required">Reversal Reason</label>
                                <textarea name="reason" id="reverseReasonInput" class="form-control" rows="3" maxlength="255" required
                                    placeholder="Enter mandatory audit reason for reversing this transaction..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top">
                            <button type="button" class="btn btn-outline-secondary btn-cancel" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger fw-semibold btn-save">Confirm Reversal</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- FIFO / FEFO Suggestions Modal (Section 14) --}}
        <div class="modal fade" id="fifoSuggestionsModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl sattva-modal-xl">
                <div class="modal-content border-0 rounded-4 shadow">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold"><i class="bi bi-sort-numeric-down me-1 text-primary"></i> FIFO / FEFO Lot Suggestions</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" data-fifo-url="{{ route('inventory.location-mapping.fifo-suggestions') }}">
                        <div class="row g-3 align-items-end mb-3">
                            <div class="col-md-5">
                                <label class="form-label required">Material</label>
                                <select id="fifoModalMaterial" class="form-select" data-searchable="1">
                                    <option value="">Select Material...</option>
                                    @foreach($materials as $m)
                                        <option value="{{ $m->id }}">{{ $m->material_code }} — {{ $m->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Warehouse (Optional)</label>
                                <select id="fifoModalWarehouse" class="form-select">
                                    <option value="">All Active Warehouses</option>
                                    @foreach($warehouses as $w)
                                        <option value="{{ $w->id }}">{{ $w->code }} - {{ $w->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Mode</label>
                                <select id="fifoModalMode" class="form-select" data-searchable="0">
                                    <option value="FEFO" selected>FEFO (Expiry)</option>
                                    <option value="FIFO">FIFO (Received)</option>
                                </select>
                            </div>
                            <div class="col-md-1">
                                <button type="button" id="fifoModalSearchBtn" class="btn btn-primary-sattva w-100">Go</button>
                            </div>
                        </div>
                        <div id="fifoModalStatus" class="small text-muted mb-2">
                            Select a material to rank eligible (Active, QC Approved/Released, non-expired) lots by FEFO or FIFO.
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Rank</th>
                                        <th>Lot Number</th>
                                        <th>Warehouse</th>
                                        <th>Storage Location</th>
                                        <th class="text-end">Available Qty</th>
                                        <th>Received Date</th>
                                        <th>Expiry Date</th>
                                        <th>QC Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody id="fifoModalBody">
                                    <tr><td colspan="9" class="text-center py-3 text-muted">Select a material above to load suggestions.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    let activeLocMapTabTarget = null;

    function escapeHtml(val) {
        return String(val ?? '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function formatReserveLotText(lot) {
        const uom = lot.uom_code ? ' ' + lot.uom_code : '';
        return `${lot.lot_number} | ${lot.item_name} | ${lot.warehouse_code} / ${lot.location} (Avail: ${lot.available_qty}${uom} | ${lot.qc_status})`;
    }

    function updateReserveLotInfo() {
        const lotSel = document.getElementById('reserveLotSelect');
        const infoEl = document.getElementById('reserveLotInfo');
        const qtyInput = document.getElementById('reserveQtyInput');
        const qtyHint = document.getElementById('reserveQtyHint');
        if (!lotSel) return;

        const opt = lotSel.options[lotSel.selectedIndex];
        if (opt && opt.value) {
            const avail = parseFloat(opt.dataset.availableQty || '0');
            const uom = opt.dataset.uomCode || '';
            const loc = opt.dataset.location || 'Warehouse Level';
            const qc = opt.dataset.qcStatus || '-';
            const exp = opt.dataset.expiryDate || '-';
            if (qtyInput) qtyInput.setAttribute('max', String(avail));
            if (qtyHint) qtyHint.textContent = `Max available: ${avail}${uom ? ' ' + uom : ''}`;
            if (infoEl) infoEl.textContent = `Location: ${loc} | QC: ${qc} | Expiry: ${exp}`;
            if (typeof window.syncUomStepFromSelect === 'function') {
                window.syncUomStepFromSelect(lotSel);
            }
        } else {
            if (qtyInput) qtyInput.removeAttribute('max');
            if (qtyHint) qtyHint.textContent = '';
            if (infoEl) infoEl.textContent = 'Select a lot to inspect location, QC status & available quantity.';
        }
    }

    async function loadReserveLots(query = '', preferredLotId = null) {
        const form = document.getElementById('reserveStockForm');
        const lotSel = document.getElementById('reserveLotSelect');
        const whSel = document.getElementById('reserveWhFilter');
        const matSel = document.getElementById('reserveMaterialFilter');
        if (!form || !lotSel) return;

        const url = form.dataset.lotsUrl;
        const qs = new URLSearchParams();
        if (whSel?.value) qs.set('warehouse_id', whSel.value);
        if (matSel?.value) qs.set('material_id', matSel.value);
        if (query) qs.set('q', query);
        const keepId = preferredLotId || lotSel.value;
        if (keepId && !query) qs.set('selected_id', keepId);

        const res = await fetch(`${url}?${qs.toString()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        const lots = data.lots || [];

        const existingSelectedOpt = keepId ? lotSel.options[lotSel.selectedIndex] : null;
        lotSel.innerHTML = '';
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = lots.length ? 'Select Available Stock Lot *' : 'No eligible lots found';
        lotSel.appendChild(emptyOpt);

        let matched = false;
        lots.forEach(function (lot) {
            const opt = document.createElement('option');
            opt.value = String(lot.id);
            opt.textContent = formatReserveLotText(lot);
            opt.dataset.availableQty = String(lot.available_qty ?? 0);
            opt.dataset.uomCode = lot.uom_code || '';
            opt.dataset.uomPrecision = String(lot.uom_precision ?? 2);
            opt.dataset.location = lot.location || 'Warehouse Level';
            opt.dataset.qcStatus = lot.qc_status || 'QC Approved';
            opt.dataset.expiryDate = lot.expiry_date || '-';
            if (keepId && String(lot.id) === String(keepId)) {
                opt.selected = true;
                matched = true;
            }
            lotSel.appendChild(opt);
        });

        if (!matched && query && existingSelectedOpt && existingSelectedOpt.value) {
            const cloned = existingSelectedOpt.cloneNode(true);
            cloned.hidden = true;
            cloned.selected = true;
            lotSel.appendChild(cloned);
            lotSel.value = cloned.value;
        } else if (matched) {
            lotSel.value = String(keepId);
        } else {
            lotSel.value = '';
        }

        updateReserveLotInfo();
    }

    function getFilterWarehouseIds() {
        const picker = document.getElementById('filterWarehousePicker');
        if (picker) {
            return Array.from(picker.querySelectorAll('.multi-wh-input:checked')).map(cb => cb.value);
        }
        const sel = document.getElementById('filterWarehouseSelect');
        return sel && sel.value ? [sel.value] : [];
    }

    async function loadFilterLocations(warehouseIds, query = '', preserveVal = '') {
        const filterForm = document.getElementById('locationMappingFilterForm');
        const locSel = document.getElementById('filterLocationSelect');
        if (!filterForm || !locSel) return;

        const baseUrl = filterForm.dataset.locationsUrl;
        const qs = new URLSearchParams();
        if (Array.isArray(warehouseIds)) {
            warehouseIds.forEach(id => { if (id) qs.append('warehouse_ids[]', id); });
        } else if (warehouseIds) {
            qs.set('warehouse_id', warehouseIds);
        }
        if (query) qs.set('q', query);
        if (!query && preserveVal) qs.set('selected_id', preserveVal);

        const res = await fetch(`${baseUrl}?${qs.toString()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        const locs = data.locations || [];

        const existingOpt = preserveVal ? locSel.options[locSel.selectedIndex] : null;
        locSel.innerHTML = '';
        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = 'All Locations';
        locSel.appendChild(allOpt);

        let matched = false;
        locs.forEach(function (loc) {
            const opt = document.createElement('option');
            opt.value = String(loc.id);
            opt.textContent = loc.location_code;
            if (preserveVal && String(loc.id) === String(preserveVal)) {
                opt.selected = true;
                matched = true;
            }
            locSel.appendChild(opt);
        });

        if (!matched && query && existingOpt && existingOpt.value) {
            const cloned = existingOpt.cloneNode(true);
            cloned.hidden = true;
            cloned.selected = true;
            locSel.appendChild(cloned);
            locSel.value = cloned.value;
        } else if (matched) {
            locSel.value = String(preserveVal);
        } else {
            locSel.value = '';
        }
    }

    function wireRemoteSearch() {
        const locSel = document.getElementById('filterLocationSelect');
        if (locSel && typeof locSel._sattvaRemoteSearch !== 'function') {
            locSel._sattvaRemoteSearch = async function (query) {
                await loadFilterLocations(getFilterWarehouseIds(), query, locSel.value);
            };
        }

        const reserveLotSel = document.getElementById('reserveLotSelect');
        if (reserveLotSel && typeof reserveLotSel._sattvaRemoteSearch !== 'function') {
            reserveLotSel._sattvaRemoteSearch = async function (query) {
                await loadReserveLots(query, reserveLotSel.value);
            };
        }
    }

    async function loadReserveFifoSuggestions() {
        const form = document.getElementById('reserveStockForm');
        const box = document.getElementById('reserveFifoBox');
        const matSel = document.getElementById('reserveMaterialFilter');
        const whSel = document.getElementById('reserveWhFilter');
        const modeSel = document.getElementById('reserveFifoMode');
        const msgEl = document.getElementById('reserveFifoMsg');
        const tableWrap = document.getElementById('reserveFifoTableWrap');
        const bodyEl = document.getElementById('reserveFifoBody');
        if (!form || !box) return;

        const matId = matSel?.value || '';
        if (!matId) {
            tableWrap.classList.add('d-none');
            msgEl.className = 'small text-warning mb-1';
            msgEl.textContent = 'Select a Material Filter first to load FIFO / FEFO suggestions.';
            return;
        }

        const qs = new URLSearchParams({ material_id: matId, mode: modeSel?.value || 'FEFO' });
        if (whSel?.value) qs.set('warehouse_id', whSel.value);

        const res = await fetch(`${form.dataset.fifoUrl}?${qs.toString()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        const lots = data.lots || [];
        if (!lots.length) {
            tableWrap.classList.add('d-none');
            msgEl.className = 'small text-warning mb-1';
            msgEl.textContent = 'No eligible lots found for this material.';
            return;
        }

        msgEl.className = 'small text-success mb-1';
        msgEl.textContent = `Showing ${lots.length} lot(s) ranked by ${data.mode}.`;
        bodyEl.innerHTML = '';
        lots.forEach(function (lot, idx) {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="small"><code>${escapeHtml(lot.lot_number)}</code>${idx === 0 ? ' <span class="badge bg-success">Top</span>' : ''}</td>
                <td class="small">${escapeHtml(lot.warehouse || '-')}</td>
                <td class="small">${escapeHtml(lot.location || 'Warehouse Level')}</td>
                <td class="text-end small fw-semibold">${lot.available_qty} ${escapeHtml(lot.uom_code || '')}</td>
                <td class="small">${escapeHtml(lot.expiry_date || '-')}</td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-success py-0 px-2 reserve-use-lot-btn">Use</button></td>
            `;
            tr.querySelector('.reserve-use-lot-btn').addEventListener('click', async function () {
                await loadReserveLots('', lot.id);
                const lotSel = document.getElementById('reserveLotSelect');
                if (lotSel) {
                    lotSel.value = String(lot.id);
                    updateReserveLotInfo();
                }
            });
            bodyEl.appendChild(tr);
        });
        tableWrap.classList.remove('d-none');
    }

    async function loadFifoModalSuggestions() {
        const modal = document.getElementById('fifoSuggestionsModal');
        const bodyWrap = modal?.querySelector('[data-fifo-url]');
        const matSel = document.getElementById('fifoModalMaterial');
        const whSel = document.getElementById('fifoModalWarehouse');
        const modeSel = document.getElementById('fifoModalMode');
        const statusEl = document.getElementById('fifoModalStatus');
        const tbody = document.getElementById('fifoModalBody');
        if (!bodyWrap || !tbody) return;

        const matId = matSel?.value || '';
        if (!matId) {
            statusEl.className = 'small text-muted mb-2';
            statusEl.textContent = 'Select a material to rank eligible (Active, QC Approved/Released, non-expired) lots by FEFO or FIFO.';
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">Select a material above to load suggestions.</td></tr>';
            return;
        }

        statusEl.className = 'small text-muted mb-2';
        statusEl.textContent = 'Loading suggestions...';

        const qs = new URLSearchParams({ material_id: matId, mode: modeSel?.value || 'FEFO' });
        if (whSel?.value) qs.set('warehouse_id', whSel.value);

        const res = await fetch(`${bodyWrap.dataset.fifoUrl}?${qs.toString()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        const lots = data.lots || [];

        if (!lots.length) {
            statusEl.className = 'small text-warning mb-2';
            statusEl.textContent = 'No eligible lots found for the selected material / warehouse.';
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">No eligible lots available.</td></tr>';
            return;
        }

        statusEl.className = 'small text-success mb-2';
        statusEl.textContent = `Showing ${lots.length} eligible lot(s) ranked by ${data.mode}.`;
        tbody.innerHTML = '';

        lots.forEach(function (lot, idx) {
            const tr = document.createElement('tr');
            const rankHtml = idx === 0
                ? '<span class="badge bg-success">#1 Recommended</span>'
                : `<span class="text-muted small">#${idx + 1}</span>`;
            tr.innerHTML = `
                <td>${rankHtml}</td>
                <td class="fw-semibold small"><code>${escapeHtml(lot.lot_number)}</code></td>
                <td class="small">${escapeHtml(lot.warehouse || '-')}</td>
                <td class="small">${escapeHtml(lot.location || 'Warehouse Level')}</td>
                <td class="text-end small fw-semibold">${lot.available_qty} ${escapeHtml(lot.uom_code || '')}</td>
                <td class="small">${escapeHtml(lot.received_date || '-')}</td>
                <td class="small">${escapeHtml(lot.expiry_date || '-')}</td>
                <td class="small"><span class="badge bg-success-subtle text-success-emphasis">${escapeHtml(lot.qc_status || '-')}</span></td>
                <td class="text-end"><button type="button" class="btn btn-sm btn-outline-success py-0 px-2 fifo-reserve-btn">Reserve</button></td>
            `;
            tr.querySelector('.fifo-reserve-btn').addEventListener('click', function () {
                const rsvModalEl = document.getElementById('reserveStockModal');
                if (!rsvModalEl) return;
                rsvModalEl.dataset.pendingLotId = String(lot.id);

                const openReserveModal = function () {
                    const rWh = document.getElementById('reserveWhFilter');
                    const rMat = document.getElementById('reserveMaterialFilter');
                    if (rWh) rWh.value = lot.warehouse_id ? String(lot.warehouse_id) : '';
                    if (rMat) rMat.value = lot.material_id ? String(lot.material_id) : '';
                    bootstrap.Modal.getOrCreateInstance(rsvModalEl).show();
                };

                const fifoBs = bootstrap.Modal.getInstance(modal);
                if (fifoBs && modal.classList.contains('show')) {
                    modal.addEventListener('hidden.bs.modal', openReserveModal, { once: true });
                    fifoBs.hide();
                } else {
                    openReserveModal();
                }
            });
            tbody.appendChild(tr);
        });
    }

    document.addEventListener('DOMContentLoaded', wireRemoteSearch);

    // Track active tab across AJAX refreshes on location-mapping
    document.addEventListener('shown.bs.tab', function (e) {
        if (e.target && e.target.closest('#locationMappingTabs')) {
            activeLocMapTabTarget = e.target.getAttribute('data-bs-target');
        }
    });

    const mainContent = document.querySelector('.main-content');
    if (mainContent) {
        const observer = new MutationObserver(function () {
            wireRemoteSearch();
            if (activeLocMapTabTarget) {
                const tabBtn = document.querySelector(`#locationMappingTabs button[data-bs-target="${activeLocMapTabTarget}"]`);
                if (tabBtn && !tabBtn.classList.contains('active')) {
                    bootstrap.Tab.getOrCreateInstance(tabBtn).show();
                }
            }
        });
        observer.observe(mainContent, { childList: true });
    }

    // Ensure remote search stays wired even after live filter / DOM updates
    document.addEventListener('mousedown', function (e) {
        const sel = e.target.closest && e.target.closest('#filterLocationSelect, #reserveLotSelect');
        if (sel) wireRemoteSearch();
    }, true);

    // Reset Storage Location value BEFORE app.js live filter runs when Warehouse filter changes
    document.addEventListener('change', function (e) {
        if (e.target && (e.target.id === 'filterWarehouseSelect' || (e.target.classList?.contains('multi-wh-input') && e.target.closest('#filterWarehousePicker')))) {
            const locSel = document.getElementById('filterLocationSelect');
            if (locSel) locSel.value = '';
            loadFilterLocations(getFilterWarehouseIds(), '', '');
        }
    }, true);

    document.addEventListener('change', function (e) {
        const el = e.target;
        if (!el) return;
        if (el.id === 'reserveWhFilter' || el.id === 'reserveMaterialFilter') {
            loadReserveLots('', '');
            const box = document.getElementById('reserveFifoBox');
            if (box && !box.classList.contains('d-none')) {
                loadReserveFifoSuggestions();
            }
        } else if (el.id === 'reserveLotSelect') {
            updateReserveLotInfo();
        } else if (el.id === 'reserveFifoMode') {
            loadReserveFifoSuggestions();
        } else if (el.id === 'fifoModalMaterial' || el.id === 'fifoModalWarehouse' || el.id === 'fifoModalMode') {
            loadFifoModalSuggestions();
        }
    });

    document.addEventListener('show.bs.modal', function (e) {
        if (e.target && e.target.id === 'reserveStockModal') {
            const modalEl = e.target;
            const form = document.getElementById('reserveStockForm');
            if (form && typeof window.clearFormValidationErrors === 'function') {
                window.clearFormValidationErrors(form);
            }
            wireRemoteSearch();
            const preferredLotId = modalEl.dataset.pendingLotId || document.getElementById('reserveLotSelect')?.value || null;
            delete modalEl.dataset.pendingLotId;
            loadReserveLots('', preferredLotId);
        }
    });

    document.addEventListener('click', function (e) {
        const resetBtn = e.target.closest('#locationMappingResetBtn');
        if (resetBtn) {
            const whSel = document.getElementById('filterWarehouseSelect');
            if (whSel) whSel.value = '';
            const picker = document.getElementById('filterWarehousePicker');
            if (picker) {
                picker.querySelectorAll('.multi-wh-input').forEach(cb => { cb.checked = false; });
                if (typeof window.initMultiWarehousePickers === 'function') {
                    window.initMultiWarehousePickers(picker.parentElement || document);
                }
            }
            loadFilterLocations([], '', '');
            return;
        }

        const relBtn = e.target.closest('.btn-open-release-modal');
        if (relBtn) {
            const modalEl = document.getElementById('releaseReservationModal');
            const form = document.getElementById('releaseReservationForm');
            if (!modalEl || !form) return;
            if (typeof window.clearFormValidationErrors === 'function') {
                window.clearFormValidationErrors(form);
            }
            form.action = relBtn.dataset.actionUrl || '';
            document.getElementById('releaseResCode').textContent = relBtn.dataset.reservationCode || '-';
            document.getElementById('releaseItemLot').textContent = `${relBtn.dataset.itemName || '-'} (${relBtn.dataset.lotNumber || '-'})`;
            const remaining = relBtn.dataset.remaining || '0';
            const uom = relBtn.dataset.uom ? ' ' + relBtn.dataset.uom : '';
            document.getElementById('releaseRemainingDisplay').textContent = `${remaining}${uom}`;
            const qtyInput = document.getElementById('releaseQtyInput');
            if (qtyInput) {
                qtyInput.value = remaining;
                qtyInput.setAttribute('max', remaining);
            }
            const reasonInput = document.getElementById('releaseReasonInput');
            if (reasonInput) reasonInput.value = '';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }

        const revBtn = e.target.closest('.btn-open-reverse-modal');
        if (revBtn) {
            const modalEl = document.getElementById('reverseTransactionModal');
            const form = document.getElementById('reverseTransactionForm');
            if (!modalEl || !form) return;
            if (typeof window.clearFormValidationErrors === 'function') {
                window.clearFormValidationErrors(form);
            }
            form.action = revBtn.dataset.actionUrl || '';
            document.getElementById('reverseTxNo').textContent = revBtn.dataset.txNumber || '-';
            document.getElementById('reverseTxSource').textContent = revBtn.dataset.txSource || '-';
            document.getElementById('reverseTxWarehouse').textContent = revBtn.dataset.txWarehouse || '-';
            const reasonInput = document.getElementById('reverseReasonInput');
            if (reasonInput) reasonInput.value = '';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            return;
        }

        if (e.target.closest('#reserveFifoSuggestBtn')) {
            const box = document.getElementById('reserveFifoBox');
            if (box) {
                box.classList.toggle('d-none');
                if (!box.classList.contains('d-none')) {
                    loadReserveFifoSuggestions();
                }
            }
            return;
        }

        if (e.target.closest('#reserveFifoCloseBtn')) {
            document.getElementById('reserveFifoBox')?.classList.add('d-none');
            return;
        }

        if (e.target.closest('#fifoModalSearchBtn')) {
            loadFifoModalSuggestions();
        }
    });
})();
</script>
@endpush
