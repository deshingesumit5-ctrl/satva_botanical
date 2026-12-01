@extends('layouts.app')
@section('title', 'Edit GRN: ' . $grn->grn_number)
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit GRN: {{ $grn->grn_number }}</h2>
            <p class="page-subtitle">
                @if($grn->purchaseOrder)
                    PO-Linked Receipt ({{ $grn->purchaseOrder->po_number }}) — Update receipt logistics, quantities, and storage allocations.
                @else
                    Direct Inward Receipt — Update supplier, logistics, materials, quantities, and warehouse locations.
                @endif
            </p>
        </div>
        <a href="{{ route('purchase.grn.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('purchase.grn.update', $grn) }}" method="POST">
                @csrf
                @method('PUT')

                @php
                    $anyLotLocked = in_array(true, $itemLocked ?? [], true);
                @endphp

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label required">Supplier</label>
                        @if($grn->purchaseOrder || $hasPurchaseInvoice)
                            <input type="hidden" name="supplier_id" value="{{ $grn->supplier_id }}">
                            <input type="text" class="form-control bg-light" value="{{ $grn->supplier->name ?? '-' }}" readonly>
                            <small class="text-muted">
                                {{ $grn->purchaseOrder ? 'Locked to linked PO supplier.' : 'Locked because Purchase Invoice exists.' }}
                            </small>
                        @else
                            <select name="supplier_id" class="form-select" required>
                                <option value="">Select Supplier</option>
                                @foreach($suppliers as $s)
                                    <option value="{{ $s->id }}" {{ (int) old('supplier_id', $grn->supplier_id) === (int) $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Receipt Date</label>
                        <input type="date" name="receipt_date" class="form-control" required
                            value="{{ old('receipt_date', $grn->receipt_date ? $grn->receipt_date->format('Y-m-d') : now()->format('Y-m-d')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Inward / Quarantine Warehouse</label>
                        <select name="warehouse_id" id="grnEditWarehouse" class="form-select" required>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}"
                                    data-detailed="{{ $wh->detailed_location_tracking ? '1' : '0' }}"
                                    {{ (int) old('warehouse_id', $grn->warehouse_id) === (int) $wh->id ? 'selected' : '' }}>
                                    {{ $wh->name }} ({{ $wh->type }})
                                </option>
                            @endforeach
                        </select>
                        @if($anyLotLocked)
                            <small class="text-muted">Warehouse cannot be changed while a lot has downstream stock usage.</small>
                        @endif
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Vendor Invoice / DC Number</label>
                        <input type="text" name="invoice_number" class="form-control" placeholder="e.g. INV-2026-991"
                            value="{{ old('invoice_number', $grn->invoice_number) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Invoice Date</label>
                        <input type="date" name="invoice_date" class="form-control"
                            value="{{ old('invoice_date', $grn->invoice_date ? $grn->invoice_date->format('Y-m-d') : '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Vehicle Registration Number</label>
                        <input type="text" name="vehicle_number" class="form-control" placeholder="e.g. MH 12 AB 1234"
                            value="{{ old('vehicle_number', $grn->vehicle_number) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Gate Pass Entry Number</label>
                        <input type="text" name="gate_pass_number" class="form-control" placeholder="e.g. GP-5542"
                            value="{{ old('gate_pass_number', $grn->gate_pass_number) }}">
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-8">
                        <label class="form-label">Remarks</label>
                        <input type="text" name="remarks" class="form-control" placeholder="Gate inward or inspection remarks..."
                            value="{{ old('remarks', $grn->clean_remarks) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">PO Reference / Status</label>
                        <div class="form-control bg-light d-flex justify-content-between align-items-center">
                            <span>{{ $grn->purchaseOrder ? $grn->purchaseOrder->po_number : 'Direct GRN' }}</span>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $grn->status }} / {{ $grn->qc_status }}</span>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                    <span>Received Materials</span>
                    @if(!$grn->purchaseOrder)
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="addGrnEditRow()">
                            <i class="bi bi-plus-lg me-1"></i> Add Material
                        </button>
                    @endif
                </h6>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th width="22%">Material</th>
                                <th width="12%">Vendor Lot No</th>
                                <th width="11%">Received Qty</th>
                                <th width="11%">Unit (UOM)</th>
                                <th width="15%">Storage Rack</th>
                                <th width="10%">Unit Rate</th>
                                <th width="13%">Expiry Date</th>
                                @if(!$grn->purchaseOrder)
                                    <th width="6%" class="text-end">Action</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="grnEditItemsBody">
                            @foreach($grn->items as $idx => $item)
                                @php
                                    $lot = $itemLots[$item->id] ?? null;
                                    $isLocked = $itemLocked[$item->id] ?? false;
                                    $maxQty = $itemMaxQty[$item->id] ?? null;
                                    $selectedUomId = $item->material?->base_uom_id ?? ($uoms->first()?->id);
                                    $selectedLocId = $lot?->storage_location_id;
                                    $uomPrecision = $item->material?->baseUom?->decimal_precision ?? 3;
                                @endphp
                                <tr class="grn-edit-row">
                                    <td>
                                        <input type="hidden" name="items[{{ $idx }}][id]" value="{{ $item->id }}">
                                        @if($item->purchase_order_item_id)
                                            <input type="hidden" name="items[{{ $idx }}][purchase_order_item_id]" value="{{ $item->purchase_order_item_id }}">
                                        @endif

                                        @if($grn->purchaseOrder || $isLocked)
                                            <input type="hidden" name="items[{{ $idx }}][material_id]" value="{{ $item->material_id }}">
                                            <div class="fw-semibold small">{{ $item->material->name ?? '-' }}</div>
                                            <small class="text-muted d-block">
                                                {{ $item->material->material_code ?? '' }} | Lot: <code>{{ $item->lot_number }}</code>
                                                @if($isLocked)
                                                    <span class="badge bg-warning-subtle text-warning-emphasis ms-1">In Use</span>
                                                @endif
                                            </small>
                                        @else
                                            <select name="items[{{ $idx }}][material_id]" class="form-select form-select-sm grn-edit-material" required>
                                                @foreach($materials as $m)
                                                    <option value="{{ $m->id }}"
                                                        data-uom-id="{{ $m->base_uom_id }}"
                                                        {{ (int) $item->material_id === (int) $m->id ? 'selected' : '' }}>
                                                        {{ $m->name }} ({{ $m->material_code }})
                                                    </option>
                                                @endforeach
                                            </select>
                                            <small class="text-muted d-block mt-1">Lot: <code>{{ $item->lot_number }}</code> ({{ $item->qc_status }})</small>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text" name="items[{{ $idx }}][vendor_lot_number]" class="form-control form-control-sm"
                                            placeholder="Vendor Lot #" value="{{ $item->remarks }}">
                                    </td>
                                    <td>
                                        <input type="number" step="{{ $item->material?->baseUom ? $item->material->baseUom->stepValue() : '0.001' }}"
                                            min="0.001"
                                            @if($maxQty !== null) max="{{ $maxQty }}" @endif
                                            name="items[{{ $idx }}][received_quantity]"
                                            data-uom-qty
                                            class="form-control form-control-sm"
                                            value="{{ (float) $item->received_qty }}"
                                            required>
                                        @if($maxQty !== null)
                                            <small class="text-muted">Max: {{ $maxQty }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if($grn->purchaseOrder || $isLocked)
                                            <input type="hidden" name="items[{{ $idx }}][uom_id]" value="{{ $selectedUomId }}">
                                            <input type="text" class="form-control form-control-sm bg-light"
                                                value="{{ $item->material?->baseUom?->display_label ?? '-' }}" readonly>
                                        @else
                                            <select name="items[{{ $idx }}][uom_id]" class="form-select form-select-sm uom-select" required>
                                                @foreach($uoms as $u)
                                                    <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}"
                                                        {{ (int) $selectedUomId === (int) $u->id ? 'selected' : '' }}>
                                                        {{ $u->display_label }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                    <td>
                                        @if($isLocked)
                                            <input type="hidden" name="items[{{ $idx }}][storage_location_id]" value="{{ $selectedLocId }}">
                                            <input type="text" class="form-control form-control-sm bg-light"
                                                value="{{ $lot?->storageLocation?->location_code ?? 'Warehouse Level' }}" readonly>
                                        @else
                                            <select name="items[{{ $idx }}][storage_location_id]" class="form-select form-select-sm grn-edit-loc">
                                                <option value="">Warehouse Level / Default</option>
                                                @foreach($locations as $loc)
                                                    <option value="{{ $loc->id }}" data-wh-id="{{ $loc->warehouse_id }}"
                                                        {{ (int) $selectedLocId === (int) $loc->id ? 'selected' : '' }}>
                                                        {{ $loc->location_code }} — {{ $loc->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="items[{{ $idx }}][unit_cost]"
                                            class="form-control form-control-sm" value="{{ (float) $item->rate }}">
                                    </td>
                                    <td>
                                        <input type="date" name="items[{{ $idx }}][expiry_date]" class="form-control form-control-sm"
                                            value="{{ $item->expiry_date ? $item->expiry_date->format('Y-m-d') : '' }}">
                                    </td>
                                    @if(!$grn->purchaseOrder)
                                        <td class="text-end">
                                            @if($isLocked)
                                                <span class="text-muted small" title="Stock already used"><i class="bi bi-lock"></i></span>
                                            @else
                                                <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeGrnEditRow(this)" title="Remove Row">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('purchase.grn.index') }}" class="btn btn-light">Cancel</a>
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Do you want to update this GRN?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    let grnEditIdx = {{ $grn->items->count() + 1 }};

    function filterGrnEditLocations() {
        const whSel = document.getElementById('grnEditWarehouse');
        if (!whSel) return;
        const whId = whSel.value || '';
        const selectedWhOpt = whSel.options[whSel.selectedIndex];
        const isDetailed = selectedWhOpt && selectedWhOpt.dataset.detailed === '1';

        document.querySelectorAll('.grn-edit-loc').forEach(function (locSel) {
            let currentValid = false;
            Array.from(locSel.options).forEach(function (opt) {
                if (!opt.value) {
                    opt.textContent = isDetailed ? 'Select Storage Location *' : 'Warehouse Level / Default';
                    return;
                }
                const optWh = opt.getAttribute('data-wh-id');
                const hidden = Boolean(whId && optWh !== whId);
                opt.hidden = hidden;
                if (!hidden && locSel.value === opt.value) {
                    currentValid = true;
                }
            });
            if (locSel.value && !currentValid) {
                locSel.value = '';
            }
            if (isDetailed) {
                locSel.setAttribute('required', 'required');
            } else {
                locSel.removeAttribute('required');
            }
        });
    }

    const whEl = document.getElementById('grnEditWarehouse');
    if (whEl) {
        whEl.addEventListener('change', filterGrnEditLocations);
        filterGrnEditLocations();
    }

    const tbody = document.getElementById('grnEditItemsBody');
    if (tbody) {
        tbody.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('grn-edit-material')) {
                const row = e.target.closest('tr');
                const opt = e.target.options[e.target.selectedIndex];
                const uomSel = row ? row.querySelector('.uom-select') : null;
                if (uomSel && opt && opt.dataset.uomId && uomSel.querySelector(`option[value="${opt.dataset.uomId}"]`)) {
                    uomSel.value = opt.dataset.uomId;
                    uomSel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        });
    }

    window.removeGrnEditRow = function (btn) {
        const body = document.getElementById('grnEditItemsBody');
        if (!body) return;
        if (body.querySelectorAll('tr').length <= 1) {
            if (typeof window.showSattvaToast === 'function') {
                window.showSattvaToast('GRN must have at least one material line item.', 'warning');
            }
            return;
        }
        btn.closest('tr').remove();
    };

    window.addGrnEditRow = function () {
        const body = document.getElementById('grnEditItemsBody');
        if (!body) return;
        const idx = grnEditIdx++;
        const tr = document.createElement('tr');
        tr.className = 'grn-edit-row';
        tr.innerHTML = `
            <td>
                <select name="items[${idx}][material_id]" class="form-select form-select-sm grn-edit-material" required>
                    <option value="">Select Material</option>
                    @foreach($materials as $m)
                        <option value="{{ $m->id }}" data-uom-id="{{ $m->base_uom_id }}">{{ $m->name }} ({{ $m->material_code }})</option>
                    @endforeach
                </select>
                <small class="text-muted d-block mt-1">New lot auto-generated on save</small>
            </td>
            <td><input type="text" name="items[${idx}][vendor_lot_number]" class="form-control form-control-sm" placeholder="Vendor Lot #"></td>
            <td><input type="number" step="0.001" min="0.001" name="items[${idx}][received_quantity]" data-uom-qty class="form-control form-control-sm" required placeholder="Quantity"></td>
            <td>
                <select name="items[${idx}][uom_id]" class="form-select form-select-sm uom-select" required>
                    @foreach($uoms as $u)
                        <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}">{{ $u->display_label }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <select name="items[${idx}][storage_location_id]" class="form-select form-select-sm grn-edit-loc">
                    <option value="">Warehouse Level / Default</option>
                    @foreach($locations as $loc)
                        <option value="{{ $loc->id }}" data-wh-id="{{ $loc->warehouse_id }}">{{ $loc->location_code }} — {{ $loc->name }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="number" step="0.01" min="0" name="items[${idx}][unit_cost]" class="form-control form-control-sm" value="0"></td>
            <td><input type="date" name="items[${idx}][expiry_date]" class="form-control form-control-sm"></td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="removeGrnEditRow(this)" title="Remove Row">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        `;
        body.appendChild(tr);
        filterGrnEditLocations();
        if (typeof window.initUomPrecisionInputs === 'function') {
            window.initUomPrecisionInputs(tr);
        }
    };
})();
</script>
@endsection
