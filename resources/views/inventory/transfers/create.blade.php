@extends('layouts.app')
@section('title', 'New Stock Transfer')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">New Stock Transfer</h2>
                <p class="page-subtitle">Transfer lots between storage locations in the same warehouse or across warehouses.</p>
            </div>
            <a href="{{ route('inventory.transfers.index') }}" class="btn btn-outline-secondary"><i
                    class="bi bi-arrow-left me-1"></i> Back</a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('inventory.transfers.store') }}" method="POST" id="stockTransferForm"
                    data-lots-url="{{ route('inventory.transfers.lots') }}"
                    data-locations-url="{{ route('inventory.transfers.locations') }}"
                    data-fifo-url="{{ route('inventory.location-mapping.fifo-suggestions') }}">
                    @csrf

                    {{-- Section 13.1 Header Metadata --}}
                    <div class="row g-3 mb-3 pb-3 border-bottom">
                        <div class="col-md-4">
                            <label class="form-label">Transfer ID</label>
                            <input type="text" class="form-control bg-light fw-semibold font-monospace"
                                value="{{ $nextTransferNo }}" readonly tabindex="-1">
                            <small class="text-muted">Auto-assigned upon posting</small>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label required">Transfer Date</label>
                            <input type="datetime-local" name="transfer_date" id="transferDateInput" class="form-control"
                                value="{{ old('transfer_date', $defaultTransferDate) }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <div class="form-control bg-light d-flex align-items-center">
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-1">
                                    <i class="bi bi-check-circle me-1"></i> Posted
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- Source / Destination Warehouse & Material Helper --}}
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label required">From Warehouse (Source Warehouse)</label>
                            <select name="from_warehouse_id" id="transferFromWh" class="form-select" data-searchable="1" required>
                                <option value="">Select Source Warehouse</option>
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}"
                                        data-code="{{ $wh->code }}"
                                        data-detailed="{{ $wh->detailed_location_tracking ? '1' : '0' }}"
                                        {{ (string) old('from_warehouse_id') === (string) $wh->id ? 'selected' : '' }}>
                                        {{ $wh->name }} ({{ $wh->code }}) — {{ $wh->detailed_location_tracking ? 'Detailed Locs' : 'Warehouse Level' }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="text-muted d-block mt-1" id="fromWhStockSummary">Select a source warehouse to view available stock lots.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label required">Destination Warehouse</label>
                            <select name="to_warehouse_id" id="transferToWh" class="form-select" data-searchable="1" required>
                                <option value="">Select Destination Warehouse</option>
                                @foreach($warehouses as $wh)
                                    <option value="{{ $wh->id }}"
                                        data-code="{{ $wh->code }}"
                                        data-detailed="{{ $wh->detailed_location_tracking ? '1' : '0' }}"
                                        {{ (string) old('to_warehouse_id') === (string) $wh->id ? 'selected' : '' }}>
                                        {{ $wh->name }} ({{ $wh->code }}) — {{ $wh->detailed_location_tracking ? 'Detailed Locs' : 'Warehouse Level' }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="text-muted d-block mt-1" id="toWhLocHint">Select destination warehouse for stock inward.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Material Filter (Optional)</label>
                            <div class="d-flex gap-2">
                                <select id="transferMaterialFilter" class="form-select" data-searchable="1">
                                    <option value="">All Materials</option>
                                    @foreach($materials as $mat)
                                        <option value="{{ $mat->id }}">{{ $mat->material_code }} — {{ $mat->name }}</option>
                                    @endforeach
                                </select>
                                <button type="button" id="transferFifoToggleBtn" class="btn btn-outline-success text-nowrap"
                                    title="Show FIFO / FEFO Lot Suggestions">
                                    <i class="bi bi-sort-numeric-down me-1"></i> FIFO / FEFO Suggest
                                </button>
                            </div>
                            <small class="text-muted d-block mt-1">Filter lots by material or preview FIFO/FEFO order.</small>
                        </div>
                    </div>

                    {{-- Inline FIFO / FEFO Suggestion Drawer --}}
                    <div id="transferFifoDrawer" class="card border-success-subtle bg-light-subtle mb-3 d-none">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                <div class="fw-semibold text-success small">
                                    <i class="bi bi-stars me-1"></i> FIFO / FEFO Lot Suggestions (Non-binding advisory)
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <select id="transferFifoMode" class="form-select form-select-sm" style="width: auto;" data-searchable="0">
                                        <option value="FEFO" selected>FEFO (Earliest Expiry)</option>
                                        <option value="FIFO">FIFO (Oldest Received)</option>
                                    </select>
                                    <button type="button" id="transferFifoFetchBtn" class="btn btn-sm btn-success">Load Suggestions</button>
                                    <button type="button" id="transferFifoCloseBtn" class="btn btn-sm btn-outline-secondary">Close</button>
                                </div>
                            </div>
                            <div id="transferFifoStatus" class="small text-muted mb-2">
                                Select a Material Filter (and optionally From Warehouse) to load FIFO/FEFO ranked lots.
                            </div>
                            <div class="table-responsive d-none" id="transferFifoTableWrap">
                                <table class="table table-sm table-bordered bg-white align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Lot Number</th>
                                            <th>Warehouse</th>
                                            <th>Location</th>
                                            <th class="text-end">Avail Qty</th>
                                            <th>Expiry</th>
                                            <th>QC Status</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="transferFifoBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-12">
                            <label class="form-label">Transfer Reason</label>
                            <input type="text" name="reason" class="form-control"
                                value="{{ old('reason') }}"
                                placeholder="e.g. Move from RM Bin B001 to Bin B002 or Solvent Warehouse">
                        </div>
                    </div>

                    <h6 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                        <span>Transfer Stock Lots</span>
                        <button type="button" class="btn btn-sm btn-outline-success" id="addTransferRowBtn"><i
                                class="bi bi-plus-lg me-1"></i> Add Lot</button>
                    </h6>

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 300px;">Available Stock Lot</th>
                                    <th style="min-width: 135px;">Source Location</th>
                                    <th style="min-width: 80px;" class="text-center">UOM</th>
                                    <th style="min-width: 135px;">Transfer Quantity</th>
                                    <th style="min-width: 230px;">Dest Storage Location</th>
                                    <th style="width: 56px;" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="transferItemsBody">
                                <tr class="transfer-item-row">
                                    <td>
                                        <select name="items[0][stock_lot_id]" class="form-select form-select-sm lot-select"
                                            data-searchable="1" required>
                                            <option value="">Select Source Warehouse first</option>
                                        </select>
                                        <small class="text-muted transfer-lot-meta d-block mt-1"></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border transfer-src-loc">-</span>
                                    </td>
                                    <td class="text-center">
                                        <input type="text" class="form-control form-control-sm bg-light text-center fw-semibold transfer-uom-display"
                                            value="-" readonly tabindex="-1">
                                    </td>
                                    <td>
                                        <input type="number" step="0.0001" min="0.0001" name="items[0][quantity]" data-uom-qty
                                            class="form-control form-control-sm transfer-qty-input" required placeholder="Quantity">
                                        <small class="text-muted transfer-avail-hint d-block mt-1"></small>
                                    </td>
                                    <td>
                                        <select name="items[0][to_location_id]"
                                            class="form-select form-select-sm transfer-dest-loc" data-searchable="1">
                                            <option value="">Select Destination Warehouse first</option>
                                        </select>
                                    </td>
                                    <td class="text-end"><button type="button"
                                            class="btn btn-sm btn-icon btn-outline-danger remove-transfer-row-btn"
                                            title="Remove row"><i class="bi bi-trash"></i></button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('inventory.transfers.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Execute Transfer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const form = document.getElementById('stockTransferForm');
        if (!form) return;

        const lotsUrl = form.dataset.lotsUrl;
        const locationsUrl = form.dataset.locationsUrl;
        const fifoUrl = form.dataset.fifoUrl;

        const fromWhEl = document.getElementById('transferFromWh');
        const toWhEl = document.getElementById('transferToWh');
        const matFilterEl = document.getElementById('transferMaterialFilter');
        const tbodyEl = document.getElementById('transferItemsBody');
        const addRowBtn = document.getElementById('addTransferRowBtn');
        const summaryEl = document.getElementById('fromWhStockSummary');
        const toHintEl = document.getElementById('toWhLocHint');

        const fifoDrawer = document.getElementById('transferFifoDrawer');
        const fifoToggleBtn = document.getElementById('transferFifoToggleBtn');
        const fifoFetchBtn = document.getElementById('transferFifoFetchBtn');
        const fifoCloseBtn = document.getElementById('transferFifoCloseBtn');
        const fifoModeSel = document.getElementById('transferFifoMode');
        const fifoStatusEl = document.getElementById('transferFifoStatus');
        const fifoTableWrap = document.getElementById('transferFifoTableWrap');
        const fifoBodyEl = document.getElementById('transferFifoBody');

        let tIdx = 1;
        let cachedSourceLots = [];
        let cachedDestLocations = [];
        let destIsDetailed = false;
        let lotsAbort = null;
        let locsAbort = null;

        function escapeHtml(val) {
            return String(val ?? '').replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function formatLotOptionText(lot) {
            const locPart = lot.location_code ? ` / ${lot.location_code}` : '';
            const uomPart = lot.uom_code ? ` ${lot.uom_code}` : '';
            const qcPart = lot.qc_status ? ` | ${lot.qc_status}` : '';
            const expPart = lot.expiry_date && lot.expiry_date !== '-' ? ` | Exp: ${lot.expiry_date}` : '';
            return `${lot.lot_number} | ${lot.item_name} | ${lot.warehouse_code}${locPart} (Avail: ${lot.available_qty}${uomPart}${qcPart}${expPart})`;
        }

        function buildLotOptionEl(lot, isSelected) {
            const opt = document.createElement('option');
            opt.value = String(lot.id);
            opt.textContent = formatLotOptionText(lot);
            opt.dataset.whId = String(lot.warehouse_id || '');
            opt.dataset.availableQty = String(lot.available_qty ?? 0);
            opt.dataset.uomCode = lot.uom_code || '';
            opt.dataset.uomPrecision = String(lot.uom_precision ?? 2);
            opt.dataset.locationCode = lot.location_code || 'Warehouse Level';
            opt.dataset.qcStatus = lot.qc_status || '';
            opt.dataset.expiryDate = lot.expiry_date || '-';
            opt.dataset.itemName = lot.item_name || '';
            if (isSelected) opt.selected = true;
            return opt;
        }

        function syncRowLotDetails(row) {
            if (!row) return;
            const lotSel = row.querySelector('.lot-select');
            const qtyInput = row.querySelector('.transfer-qty-input');
            const hint = row.querySelector('.transfer-avail-hint');
            const srcLocBadge = row.querySelector('.transfer-src-loc');
            const uomDisplay = row.querySelector('.transfer-uom-display');
            const metaEl = row.querySelector('.transfer-lot-meta');
            const opt = lotSel ? lotSel.options[lotSel.selectedIndex] : null;

            if (opt && opt.value) {
                const avail = parseFloat(opt.dataset.availableQty || '0');
                const uom = opt.dataset.uomCode || '';
                const locCode = opt.dataset.locationCode || 'Warehouse Level';
                const qc = opt.dataset.qcStatus || '-';
                const exp = opt.dataset.expiryDate || '-';
                if (qtyInput) qtyInput.setAttribute('max', String(avail));
                if (hint) hint.textContent = `Avail: ${avail}${uom ? ' ' + uom : ''}`;
                if (srcLocBadge) srcLocBadge.textContent = locCode;
                if (uomDisplay) uomDisplay.value = uom || '-';
                if (metaEl) metaEl.textContent = `QC: ${qc} | Expiry: ${exp}`;
                if (typeof window.syncUomStepFromSelect === 'function') {
                    window.syncUomStepFromSelect(lotSel);
                }
            } else {
                if (qtyInput) qtyInput.removeAttribute('max');
                if (hint) hint.textContent = '';
                if (srcLocBadge) srcLocBadge.textContent = '-';
                if (uomDisplay) uomDisplay.value = '-';
                if (metaEl) metaEl.textContent = '';
            }
        }

        function applyLotsToSelect(sel, lots, preserveSelectedOpt) {
            const fromWhId = fromWhEl?.value || '';
            const currentVal = sel.value;
            const existingSelectedOpt = currentVal ? sel.options[sel.selectedIndex] : null;

            sel.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            if (!fromWhId) {
                placeholder.textContent = 'Select Source Warehouse first';
            } else if (!lots.length) {
                placeholder.textContent = 'No eligible lots found';
            } else {
                placeholder.textContent = 'Select Available Stock Lot *';
            }
            sel.appendChild(placeholder);

            let matched = false;
            lots.forEach(function (lot) {
                const isSel = currentVal && String(lot.id) === String(currentVal);
                if (isSel) matched = true;
                sel.appendChild(buildLotOptionEl(lot, isSel));
            });

            if (!matched && preserveSelectedOpt && existingSelectedOpt && existingSelectedOpt.value) {
                const cloned = existingSelectedOpt.cloneNode(true);
                cloned.hidden = true;
                cloned.selected = true;
                sel.appendChild(cloned);
                sel.value = cloned.value;
            } else if (matched) {
                sel.value = currentVal;
            } else {
                sel.value = '';
            }
        }

        function attachLotRemoteSearch(sel) {
            if (!sel) return;
            sel._sattvaRemoteSearch = async function (query) {
                const fromWhId = fromWhEl?.value || '';
                if (!fromWhId) return;
                const qs = new URLSearchParams({
                    warehouse_id: fromWhId,
                    q: query || '',
                });
                if (matFilterEl?.value) qs.set('material_id', matFilterEl.value);
                if (!query && sel.value) qs.set('selected_id', sel.value);

                const res = await fetch(`${lotsUrl}?${qs.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();
                applyLotsToSelect(sel, data.lots || [], Boolean(query));
            };
        }

        async function loadSourceLots() {
            const fromWhId = fromWhEl?.value || '';
            const matId = matFilterEl?.value || '';

            if (!fromWhId) {
                cachedSourceLots = [];
                if (summaryEl) {
                    summaryEl.className = 'text-muted d-block mt-1';
                    summaryEl.textContent = 'Select a source warehouse to view available stock lots.';
                }
                document.querySelectorAll('.lot-select').forEach(function (sel) {
                    sel.value = '';
                    applyLotsToSelect(sel, [], false);
                    syncRowLotDetails(sel.closest('tr'));
                });
                return;
            }

            if (lotsAbort) lotsAbort.abort();
            lotsAbort = new AbortController();

            const qs = new URLSearchParams({ warehouse_id: fromWhId });
            if (matId) qs.set('material_id', matId);

            try {
                const res = await fetch(`${lotsUrl}?${qs.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: lotsAbort.signal,
                });
                if (!res.ok) return;
                const data = await res.json();
                cachedSourceLots = data.lots || [];

                if (summaryEl) {
                    summaryEl.className = 'd-block mt-1';
                    if (data.total === 0) {
                        summaryEl.classList.add('text-warning');
                        summaryEl.textContent = 'No eligible (QC Approved/Released, non-expired) lots in this source warehouse.';
                    } else {
                        summaryEl.classList.add('text-success');
                        const moreTxt = data.has_more ? ` (showing top ${cachedSourceLots.length}; type to search all)` : '';
                        summaryEl.textContent = `${data.total} eligible lot(s) (Total Avail: ${data.total_available_qty})${moreTxt}.`;
                    }
                }

                document.querySelectorAll('.lot-select').forEach(function (sel) {
                    const prevVal = sel.value;
                    applyLotsToSelect(sel, cachedSourceLots, false);
                    if (prevVal && !cachedSourceLots.some(l => String(l.id) === String(prevVal))) {
                        sel.value = '';
                    }
                    syncRowLotDetails(sel.closest('tr'));
                });
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
        }

        function applyLocationsToSelect(sel, locations, preserveSelectedOpt) {
            const toWhId = toWhEl?.value || '';
            const currentVal = sel.value;
            const existingSelectedOpt = currentVal ? sel.options[sel.selectedIndex] : null;

            sel.innerHTML = '';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            if (!toWhId) {
                placeholder.textContent = 'Select Destination Warehouse first';
            } else if (!destIsDetailed) {
                placeholder.textContent = 'Warehouse Level (No Location Required)';
            } else {
                placeholder.textContent = 'Select Dest Storage Location *';
            }
            sel.appendChild(placeholder);

            let matched = false;
            if (destIsDetailed) {
                locations.forEach(function (loc) {
                    const opt = document.createElement('option');
                    opt.value = String(loc.id);
                    opt.textContent = `${loc.location_code} — ${loc.name}`;
                    if (currentVal && String(loc.id) === String(currentVal)) {
                        opt.selected = true;
                        matched = true;
                    }
                    sel.appendChild(opt);
                });
                sel.setAttribute('required', 'required');
            } else {
                sel.removeAttribute('required');
            }

            if (!matched && preserveSelectedOpt && existingSelectedOpt && existingSelectedOpt.value) {
                const cloned = existingSelectedOpt.cloneNode(true);
                cloned.hidden = true;
                cloned.selected = true;
                sel.appendChild(cloned);
                sel.value = cloned.value;
            } else if (matched) {
                sel.value = currentVal;
            } else {
                sel.value = '';
            }
        }

        function attachDestLocRemoteSearch(sel) {
            if (!sel) return;
            sel._sattvaRemoteSearch = async function (query) {
                const toWhId = toWhEl?.value || '';
                if (!toWhId || !destIsDetailed) return;
                const qs = new URLSearchParams({
                    warehouse_id: toWhId,
                    q: query || '',
                });
                if (!query && sel.value) qs.set('selected_id', sel.value);

                const res = await fetch(`${locationsUrl}?${qs.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();
                applyLocationsToSelect(sel, data.locations || [], Boolean(query));
            };
        }

        async function loadDestLocations() {
            const toWhId = toWhEl?.value || '';
            const selectedOpt = toWhEl ? toWhEl.options[toWhEl.selectedIndex] : null;
            destIsDetailed = Boolean(selectedOpt && selectedOpt.dataset.detailed === '1');

            if (!toWhId) {
                cachedDestLocations = [];
                if (toHintEl) toHintEl.textContent = 'Select destination warehouse for stock inward.';
                document.querySelectorAll('.transfer-dest-loc').forEach(sel => applyLocationsToSelect(sel, [], false));
                return;
            }

            if (!destIsDetailed) {
                cachedDestLocations = [];
                if (toHintEl) toHintEl.textContent = 'Warehouse-level tracking enabled (storage location not required).';
                document.querySelectorAll('.transfer-dest-loc').forEach(sel => {
                    sel.value = '';
                    applyLocationsToSelect(sel, [], false);
                });
                return;
            }

            if (toHintEl) toHintEl.textContent = 'Detailed storage location is mandatory (type in location box to search all bins).';
            if (locsAbort) locsAbort.abort();
            locsAbort = new AbortController();

            try {
                const res = await fetch(`${locationsUrl}?warehouse_id=${encodeURIComponent(toWhId)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: locsAbort.signal,
                });
                if (!res.ok) return;
                const data = await res.json();
                cachedDestLocations = data.locations || [];
                if (toHintEl && data.total > 0) {
                    const moreNote = data.has_more ? ` (showing ${cachedDestLocations.length} of ${data.total}; type to search)` : ` (${data.total} active storage location(s))`;
                    toHintEl.textContent = `Detailed storage location mandatory${moreNote}.`;
                }
                document.querySelectorAll('.transfer-dest-loc').forEach(sel => {
                    sel.value = '';
                    applyLocationsToSelect(sel, cachedDestLocations, false);
                });
            } catch (err) {
                if (err.name !== 'AbortError') console.error(err);
            }
        }

        async function loadFifoSuggestions() {
            const matId = matFilterEl?.value || '';
            const whId = fromWhEl?.value || '';
            const mode = fifoModeSel?.value || 'FEFO';

            if (!matId) {
                fifoTableWrap.classList.add('d-none');
                fifoStatusEl.className = 'small text-warning mb-2';
                fifoStatusEl.textContent = 'Please select a Material in the Material Filter dropdown to fetch FIFO / FEFO suggestions.';
                return;
            }

            fifoStatusEl.className = 'small text-muted mb-2';
            fifoStatusEl.textContent = 'Loading FIFO / FEFO suggestions...';

            const qs = new URLSearchParams({ material_id: matId, mode: mode });
            if (whId) qs.set('warehouse_id', whId);

            try {
                const res = await fetch(`${fifoUrl}?${qs.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();
                const lots = data.lots || [];

                if (!lots.length) {
                    fifoTableWrap.classList.add('d-none');
                    fifoStatusEl.className = 'small text-warning mb-2';
                    fifoStatusEl.textContent = 'No eligible (active, QC approved, non-expired) lots found for this material.';
                    return;
                }

                fifoStatusEl.className = 'small text-success mb-2';
                fifoStatusEl.textContent = `Showing ${lots.length} eligible lot(s) ranked by ${data.mode}.`;
                fifoBodyEl.innerHTML = '';

                lots.forEach(function (lot, idx) {
                    const tr = document.createElement('tr');
                    const rankBadge = idx === 0
                        ? '<span class="badge bg-success">#1 Recommended</span>'
                        : `<span class="text-muted small">#${idx + 1}</span>`;
                    tr.innerHTML = `
                        <td>${rankBadge}</td>
                        <td class="fw-semibold small"><code>${escapeHtml(lot.lot_number)}</code></td>
                        <td class="small">${escapeHtml(lot.warehouse || '-')}</td>
                        <td class="small">${escapeHtml(lot.location || 'Warehouse Level')}</td>
                        <td class="text-end small fw-semibold">${lot.available_qty} ${escapeHtml(lot.uom_code || '')}</td>
                        <td class="small">${escapeHtml(lot.expiry_date || '-')}</td>
                        <td class="small"><span class="badge bg-success-subtle text-success-emphasis">${escapeHtml(lot.qc_status || '-')}</span></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-xs btn-sm btn-outline-success transfer-use-suggested-btn">Use Lot</button>
                        </td>
                    `;
                    tr.querySelector('.transfer-use-suggested-btn').addEventListener('click', async function () {
                        await selectSuggestedLotIntoTransferRow(lot);
                    });
                    fifoBodyEl.appendChild(tr);
                });

                fifoTableWrap.classList.remove('d-none');
            } catch (err) {
                fifoStatusEl.className = 'small text-danger mb-2';
                fifoStatusEl.textContent = 'Failed to fetch FIFO / FEFO suggestions.';
            }
        }

        async function selectSuggestedLotIntoTransferRow(lot) {
            if (fromWhEl && String(fromWhEl.value) !== String(lot.warehouse_id)) {
                fromWhEl.value = String(lot.warehouse_id);
                await loadSourceLots();
            }

            let targetRow = Array.from(tbodyEl.querySelectorAll('tr.transfer-item-row')).find(function (r) {
                const s = r.querySelector('.lot-select');
                return s && !s.value;
            });
            if (!targetRow) {
                targetRow = addTransferRow();
            }
            const sel = targetRow?.querySelector('.lot-select');
            if (!sel) return;

            if (!Array.from(sel.options).some(o => String(o.value) === String(lot.id))) {
                const whOpt = fromWhEl ? fromWhEl.options[fromWhEl.selectedIndex] : null;
                const matOpt = matFilterEl ? matFilterEl.options[matFilterEl.selectedIndex] : null;
                sel.appendChild(buildLotOptionEl({
                    id: lot.id,
                    lot_number: lot.lot_number,
                    warehouse_id: lot.warehouse_id,
                    warehouse_code: whOpt?.dataset?.code || '',
                    location_code: lot.location || 'Warehouse Level',
                    item_name: matOpt?.textContent || '',
                    available_qty: lot.available_qty,
                    uom_code: lot.uom_code || '',
                    uom_precision: lot.uom_precision ?? 2,
                    qc_status: lot.qc_status || '',
                    expiry_date: lot.expiry_date || '-',
                }, true));
            }
            sel.value = String(lot.id);
            syncRowLotDetails(targetRow);
        }

        function addTransferRow() {
            const idx = tIdx++;
            const tr = document.createElement('tr');
            tr.className = 'transfer-item-row';
            tr.innerHTML = `
                <td>
                    <select name="items[${idx}][stock_lot_id]" class="form-select form-select-sm lot-select" data-searchable="1" required>
                        <option value="">Select Source Warehouse first</option>
                    </select>
                    <small class="text-muted transfer-lot-meta d-block mt-1"></small>
                </td>
                <td>
                    <span class="badge bg-light text-dark border transfer-src-loc">-</span>
                </td>
                <td class="text-center">
                    <input type="text" class="form-control form-control-sm bg-light text-center fw-semibold transfer-uom-display"
                        value="-" readonly tabindex="-1">
                </td>
                <td>
                    <input type="number" step="0.0001" min="0.0001" name="items[${idx}][quantity]" data-uom-qty
                        class="form-control form-control-sm transfer-qty-input" required placeholder="Quantity">
                    <small class="text-muted transfer-avail-hint d-block mt-1"></small>
                </td>
                <td>
                    <select name="items[${idx}][to_location_id]" class="form-select form-select-sm transfer-dest-loc" data-searchable="1">
                        <option value="">Select Destination Warehouse first</option>
                    </select>
                </td>
                <td class="text-end">
                    <button type="button" class="btn btn-sm btn-icon btn-outline-danger remove-transfer-row-btn" title="Remove row">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            `;
            tbodyEl.appendChild(tr);

            const newLotSel = tr.querySelector('.lot-select');
            const newDestSel = tr.querySelector('.transfer-dest-loc');
            attachLotRemoteSearch(newLotSel);
            attachDestLocRemoteSearch(newDestSel);
            applyLotsToSelect(newLotSel, cachedSourceLots, false);
            applyLocationsToSelect(newDestSel, cachedDestLocations, false);
            syncRowLotDetails(tr);
            if (typeof window.initUomPrecisionInputs === 'function') window.initUomPrecisionInputs(tr);
            return tr;
        }

        // Wire initial row
        document.querySelectorAll('#transferItemsBody .lot-select').forEach(attachLotRemoteSearch);
        document.querySelectorAll('#transferItemsBody .transfer-dest-loc').forEach(attachDestLocRemoteSearch);

        if (fromWhEl) {
            fromWhEl.addEventListener('change', function () {
                loadSourceLots();
                if (fifoDrawer && !fifoDrawer.classList.contains('d-none') && matFilterEl?.value) {
                    loadFifoSuggestions();
                }
            });
        }
        if (matFilterEl) {
            matFilterEl.addEventListener('change', function () {
                loadSourceLots();
                if (fifoDrawer && !fifoDrawer.classList.contains('d-none')) {
                    loadFifoSuggestions();
                }
            });
        }
        if (toWhEl) {
            toWhEl.addEventListener('change', loadDestLocations);
        }
        if (addRowBtn) {
            addRowBtn.addEventListener('click', addTransferRow);
        }
        if (tbodyEl) {
            tbodyEl.addEventListener('change', function (e) {
                if (e.target && e.target.classList.contains('lot-select')) {
                    syncRowLotDetails(e.target.closest('tr'));
                }
            });
            tbodyEl.addEventListener('click', function (e) {
                const btn = e.target.closest('.remove-transfer-row-btn');
                if (!btn) return;
                if (tbodyEl.querySelectorAll('tr.transfer-item-row').length <= 1) {
                    if (typeof window.showSattvaToast === 'function') {
                        window.showSattvaToast('At least one transfer lot row is required.', 'warning');
                    }
                    return;
                }
                btn.closest('tr').remove();
            });
        }

        if (fifoToggleBtn && fifoDrawer) {
            fifoToggleBtn.addEventListener('click', function () {
                fifoDrawer.classList.toggle('d-none');
                if (!fifoDrawer.classList.contains('d-none')) {
                    loadFifoSuggestions();
                }
            });
        }
        if (fifoFetchBtn) fifoFetchBtn.addEventListener('click', loadFifoSuggestions);
        if (fifoModeSel) fifoModeSel.addEventListener('change', loadFifoSuggestions);
        if (fifoCloseBtn && fifoDrawer) {
            fifoCloseBtn.addEventListener('click', function () {
                fifoDrawer.classList.add('d-none');
            });
        }

        // Initial hydration
        loadSourceLots();
        loadDestLocations();
    })();
    </script>
@endsection
