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
                <form action="{{ route('inventory.transfers.store') }}" method="POST">
                    @csrf
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label required">From Warehouse (Source Warehouse)</label>
                            <select name="from_warehouse_id" id="transferFromWh" class="form-select" required>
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
                        <div class="col-md-6">
                            <label class="form-label required">Destination Warehouse</label>
                            <select name="to_warehouse_id" id="transferToWh" class="form-select" required>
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
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="addTransferRow()"><i
                                class="bi bi-plus-lg me-1"></i> Add Lot</button>
                    </h6>

                    <div class="table-responsive mb-4">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th width="45%">Available Stock Lot (Source Warehouse / Location)</th>
                                    <th width="20%">Transfer Quantity</th>
                                    <th width="25%">Dest Storage Location</th>
                                    <th width="10%" class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody id="transferItemsBody">
                                <tr class="transfer-item-row">
                                    <td>
                                        <select name="items[0][stock_lot_id]" class="form-select form-select-sm lot-select"
                                            required>
                                            <option value="">Select Source Warehouse first</option>
                                            @foreach($lots as $lot)
                                                @php
                                                    $lotUom = $lot->uom?->uom_code ?? $lot->material?->baseUom?->uom_code ?? $lot->product?->baseUom?->uom_code ?? '';
                                                @endphp
                                                <option value="{{ $lot->id }}"
                                                    data-wh-id="{{ $lot->warehouse_id }}"
                                                    data-available-qty="{{ (float) $lot->available_qty }}"
                                                    data-uom-code="{{ $lotUom }}"
                                                    data-uom-precision="{{ $lot->uom?->decimal_precision ?? $lot->material?->baseUom?->decimal_precision ?? $lot->product?->baseUom?->decimal_precision ?? 2 }}">
                                                    {{ $lot->lot_number }} |
                                                    {{ $lot->material->name ?? $lot->product->name ?? '' }} |
                                                    {{ $lot->warehouse?->code }}{{ $lot->storageLocation ? ' / ' . $lot->storageLocation->location_code : '' }}
                                                    (Avail: {{ (float) $lot->available_qty }}
                                                    {{ $lotUom }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" step="0.0001" min="0.0001" name="items[0][quantity]" data-uom-qty
                                            class="form-control form-control-sm transfer-qty-input" required placeholder="Quantity">
                                        <small class="text-muted transfer-avail-hint d-block mt-1"></small>
                                    </td>
                                    <td>
                                        <select name="items[0][to_location_id]"
                                            class="form-select form-select-sm transfer-dest-loc" data-searchable="1">
                                            <option value="">Warehouse Level / Select Location</option>
                                            @foreach($locations as $loc)
                                                <option value="{{ $loc->id }}" data-wh-id="{{ $loc->warehouse_id }}">
                                                    {{ $loc->location_code }} — {{ $loc->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="text-end"><button type="button"
                                            class="btn btn-sm btn-icon btn-outline-danger"
                                            onclick="removeTransferRow(this)"><i class="bi bi-trash"></i></button></td>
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
        let tIdx = 1;

        function syncRowLotAvailability(row) {
            if (!row) return;
            const lotSel = row.querySelector('.lot-select');
            const qtyInput = row.querySelector('.transfer-qty-input');
            const hint = row.querySelector('.transfer-avail-hint');
            const opt = lotSel ? lotSel.options[lotSel.selectedIndex] : null;
            if (opt && opt.value) {
                const avail = parseFloat(opt.dataset.availableQty || '0');
                const uom = opt.dataset.uomCode || '';
                if (qtyInput) {
                    qtyInput.setAttribute('max', String(avail));
                }
                if (hint) {
                    hint.textContent = `Avail: ${avail}${uom ? ' ' + uom : ''}`;
                }
            } else {
                if (qtyInput) {
                    qtyInput.removeAttribute('max');
                }
                if (hint) {
                    hint.textContent = '';
                }
            }
        }

        function filterTransferLotOptions() {
            const fromWhSel = document.getElementById('transferFromWh');
            const fromWhId = fromWhSel?.value || '';
            const summaryEl = document.getElementById('fromWhStockSummary');

            let matchCount = 0;
            let totalAvail = 0;
            const firstLotSel = document.querySelector('.lot-select');
            if (firstLotSel && fromWhId) {
                Array.from(firstLotSel.options).forEach(opt => {
                    if (!opt.value) return;
                    if (opt.getAttribute('data-wh-id') === fromWhId) {
                        matchCount++;
                        totalAvail += parseFloat(opt.dataset.availableQty || '0');
                    }
                });
            }

            if (summaryEl) {
                summaryEl.classList.remove('text-muted', 'text-success', 'text-warning');
                if (!fromWhId) {
                    summaryEl.classList.add('text-muted');
                    summaryEl.textContent = 'Select a source warehouse to view available stock lots.';
                } else if (matchCount === 0) {
                    summaryEl.classList.add('text-warning');
                    summaryEl.textContent = 'No available stock lots in the selected source warehouse.';
                } else {
                    summaryEl.classList.add('text-success');
                    summaryEl.textContent = `${matchCount} available lot(s) (Total Avail Qty: ${Number(totalAvail.toFixed(4))}) in selected source warehouse.`;
                }
            }

            document.querySelectorAll('.lot-select').forEach(sel => {
                let currentValid = false;
                Array.from(sel.options).forEach(opt => {
                    if (!opt.value) {
                        if (!fromWhId) {
                            opt.textContent = 'Select Source Warehouse first';
                        } else if (matchCount === 0) {
                            opt.textContent = 'No available stock in selected warehouse';
                        } else {
                            opt.textContent = 'Select Lot';
                        }
                        return;
                    }
                    const optWh = opt.getAttribute('data-wh-id');
                    const hidden = !fromWhId || optWh !== fromWhId;
                    opt.hidden = hidden;
                    if (!hidden && sel.value === opt.value) {
                        currentValid = true;
                    }
                });

                if (sel.value && !currentValid) {
                    sel.value = '';
                }
                syncRowLotAvailability(sel.closest('tr'));
            });
        }

        function filterTransferLocOptions() {
            const toWhSel = document.getElementById('transferToWh');
            const whId = toWhSel?.value || '';
            const selectedOpt = toWhSel ? toWhSel.options[toWhSel.selectedIndex] : null;
            const isDetailed = selectedOpt && selectedOpt.dataset.detailed === '1';
            const hintEl = document.getElementById('toWhLocHint');

            if (hintEl) {
                if (!whId) {
                    hintEl.textContent = 'Select destination warehouse for stock inward.';
                } else if (isDetailed) {
                    hintEl.textContent = 'Detailed storage location is mandatory for this destination warehouse.';
                } else {
                    hintEl.textContent = 'Warehouse-level tracking enabled (storage location optional).';
                }
            }

            document.querySelectorAll('.transfer-dest-loc').forEach(sel => {
                let currentValid = false;
                Array.from(sel.options).forEach(opt => {
                    if (!opt.value) {
                        opt.textContent = isDetailed ? 'Select Dest Storage Location *' : 'Warehouse Level / Select Location';
                        return;
                    }
                    const optWh = opt.getAttribute('data-wh-id');
                    const hidden = Boolean(whId && optWh !== whId);
                    opt.hidden = hidden;
                    if (!hidden && sel.value === opt.value) {
                        currentValid = true;
                    }
                });
                if (sel.value && !currentValid) {
                    sel.value = '';
                }
                if (isDetailed) {
                    sel.setAttribute('required', 'required');
                } else {
                    sel.removeAttribute('required');
                }
            });
        }

        const fromWhEl = document.getElementById('transferFromWh');
        const toWhEl = document.getElementById('transferToWh');
        const tbodyEl = document.getElementById('transferItemsBody');

        if (fromWhEl) {
            fromWhEl.addEventListener('change', filterTransferLotOptions);
        }
        if (toWhEl) {
            toWhEl.addEventListener('change', filterTransferLocOptions);
        }
        if (tbodyEl) {
            tbodyEl.addEventListener('change', function (e) {
                if (e.target && e.target.classList.contains('lot-select')) {
                    syncRowLotAvailability(e.target.closest('tr'));
                }
            });
        }

        filterTransferLotOptions();
        filterTransferLocOptions();

        window.removeTransferRow = function (btn) {
            const tbody = document.getElementById('transferItemsBody');
            if (!tbody) return;
            if (tbody.querySelectorAll('tr').length <= 1) {
                if (typeof window.showSattvaToast === 'function') {
                    window.showSattvaToast('At least one transfer lot row is required.', 'warning');
                }
                return;
            }
            btn.closest('tr').remove();
        };

        window.addTransferRow = function () {
            const tbody = document.getElementById('transferItemsBody');
            if (!tbody) return;
            const idx = tIdx++;
            const tr = document.createElement('tr');
            tr.className = 'transfer-item-row';
            tr.innerHTML = `
            <td>
                <select name="items[${idx}][stock_lot_id]" class="form-select form-select-sm lot-select" required>
                    <option value="">Select Source Warehouse first</option>
                    @foreach($lots as $lot)
                        @php
                            $lotUom = $lot->uom?->uom_code ?? $lot->material?->baseUom?->uom_code ?? $lot->product?->baseUom?->uom_code ?? '';
                        @endphp
                        <option value="{{ $lot->id }}"
                            data-wh-id="{{ $lot->warehouse_id }}"
                            data-available-qty="{{ (float) $lot->available_qty }}"
                            data-uom-code="{{ $lotUom }}"
                            data-uom-precision="{{ $lot->uom?->decimal_precision ?? $lot->material?->baseUom?->decimal_precision ?? $lot->product?->baseUom?->decimal_precision ?? 2 }}">
                            {{ $lot->lot_number }} | {{ $lot->material->name ?? $lot->product->name ?? '' }} | {{ $lot->warehouse?->code }}{{ $lot->storageLocation ? ' / ' . $lot->storageLocation->location_code : '' }} (Avail: {{ (float) $lot->available_qty }} {{ $lotUom }})
                        </option>
                    @endforeach
                </select>
            </td>
            <td>
                <input type="number" step="0.0001" min="0.0001" name="items[${idx}][quantity]" data-uom-qty class="form-control form-control-sm transfer-qty-input" required placeholder="Quantity">
                <small class="text-muted transfer-avail-hint d-block mt-1"></small>
            </td>
            <td>
                <select name="items[${idx}][to_location_id]" class="form-select form-select-sm transfer-dest-loc" data-searchable="1">
                    <option value="">Warehouse Level / Select Location</option>
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" data-wh-id="{{ $loc->warehouse_id }}">{{ $loc->location_code }} — {{ $loc->name }}</option>
                    @endforeach
                </select>
            </td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeTransferRow(this)"><i class="bi bi-trash"></i></button></td>
        `;
            tbody.appendChild(tr);
            filterTransferLotOptions();
            filterTransferLocOptions();
            if (typeof window.initUomPrecisionInputs === 'function') window.initUomPrecisionInputs(tr);
        };
    })();
    </script>
@endsection
