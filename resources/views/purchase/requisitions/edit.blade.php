@extends('layouts.app')
@section('title', 'Edit Purchase Requisition')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Requisition: {{ $requisition->pr_number }}</h2>
            <p class="page-subtitle">Update indent details before approval.</p>
        </div>
        <a href="{{ route('purchase.requisitions.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('purchase.requisitions.update', $requisition) }}" method="POST">
                @csrf @method('PUT')
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <label class="form-label required">Plant Facility</label>
                        <select name="plant_id" class="form-select" required>
                            @foreach($plants as $p)
                                <option value="{{ $p->id }}" {{ $requisition->plant_id == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Requesting Department</label>
                        <select name="department_id" class="form-select" required>
                            @foreach($departments as $d)
                                <option value="{{ $d->id }}" {{ $requisition->department_id == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Required By Date</label>
                        <input type="date" name="required_by_date" class="form-control" required value="{{ old('required_by_date', $requisition->required_by_date ? \Carbon\Carbon::parse($requisition->required_by_date)->format('Y-m-d') : '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Priority</label>
                        <select name="priority" class="form-select" required>
                            @foreach(['Low', 'Medium', 'High', 'Urgent'] as $prio)
                                <option value="{{ $prio }}" {{ old('priority', $requisition->priority ?? 'Medium') === $prio ? 'selected' : '' }}>{{ $prio }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Purpose / Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2">{{ old('remarks', $requisition->remarks) }}</textarea>
                </div>

                <h6 class="fw-bold mb-3 d-flex justify-content-between align-items-center">
                    <span>Requisition Line Items</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addPrRow()"><i class="bi bi-plus-lg me-1"></i> Add Material</button>
                </h6>

                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th width="34%">Material</th>
                                <th width="18%">Available Stock Now</th>
                                <th width="20%">Qty to Order</th>
                                <th width="20%">Unit (UOM)</th>
                                <th width="8%" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody id="prItemsBody">
                            @foreach($requisition->items as $idx => $item)
                            @php
                                $liveQty = $materialStockMap[$item->material_id] ?? ($item->available_stock ?? 0);
                                $formattedLive = rtrim(rtrim(number_format((float) $liveQty, 4, '.', ''), '0'), '.');
                                $itemUomCode = $item->material?->baseUom?->uom_code ?? ($item->uom?->uom_code ?? '-');
                            @endphp
                            <tr>
                                <td>
                                    <select name="items[{{ $idx }}][material_id]" class="form-select form-select-sm pr-mat-select" required>
                                        @foreach($materials as $m)
                                            <option value="{{ $m->id }}"
                                                data-available-stock="{{ $materialStockMap[$m->id] ?? 0 }}"
                                                data-uom-id="{{ $m->base_uom_id }}"
                                                data-uom-code="{{ $m->baseUom->uom_code ?? '' }}"
                                                {{ $item->material_id == $m->id ? 'selected' : '' }}>{{ $m->name }} ({{ $m->material_code }})</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="0.0001" name="items[{{ $idx }}][available_stock]" class="form-control bg-light pr-avail-input" value="{{ $formattedLive !== '' ? $formattedLive : '0' }}" readonly>
                                        <span class="input-group-text pr-avail-uom">{{ $itemUomCode }}</span>
                                    </div>
                                </td>
                                <td><input type="number" step="0.001" min="0.001" name="items[{{ $idx }}][quantity]" data-uom-qty class="form-control form-control-sm" value="{{ $item->quantity }}" required></td>
                                <td>
                                    <select name="items[{{ $idx }}][uom_id]" class="form-select form-select-sm uom-select" required>
                                        @foreach($uoms as $u)
                                            <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}" {{ $item->uom_id == $u->id ? 'selected' : '' }}>{{ $u->display_label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('purchase.requisitions.index') }}" class="btn btn-light">Cancel</a>
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Do you want to update this Requisition?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    let prIdx = {{ $requisition->items->count() + 1 }};
    function syncPrRowStock(tr, preserveUom) {
        if (!tr) return;
        const matSel = tr.querySelector('.pr-mat-select');
        const availInp = tr.querySelector('.pr-avail-input');
        const availUom = tr.querySelector('.pr-avail-uom');
        const uomSel = tr.querySelector('.uom-select');
        const opt = matSel?.options[matSel.selectedIndex];
        if (opt && opt.value) {
            const qty = parseFloat(opt.dataset.availableStock || '0');
            if (availInp) availInp.value = Number((isNaN(qty) ? 0 : qty).toFixed(4)).toString();
            if (availUom) availUom.textContent = opt.dataset.uomCode || '-';
            if (!preserveUom && uomSel && opt.dataset.uomId && uomSel.querySelector(`option[value="${opt.dataset.uomId}"]`)) {
                uomSel.value = opt.dataset.uomId;
                if (typeof window.syncUomStepFromSelect === 'function') window.syncUomStepFromSelect(uomSel);
            }
        } else {
            if (availInp) availInp.value = '0';
            if (availUom) availUom.textContent = '-';
        }
    }

    const tbody = document.getElementById('prItemsBody');
    if (tbody && tbody.dataset.prStockInit !== '1') {
        tbody.dataset.prStockInit = '1';
        tbody.addEventListener('change', function (e) {
            if (e.target.classList.contains('pr-mat-select')) {
                syncPrRowStock(e.target.closest('tr'), false);
            }
        });
        tbody.querySelectorAll('tr').forEach(tr => syncPrRowStock(tr, true));
    }

    window.addPrRow = function () {
        const body = document.getElementById('prItemsBody');
        if (!body) return;
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select name="items[${prIdx}][material_id]" class="form-select form-select-sm pr-mat-select" required>
                    <option value="">Select Material</option>
                    @foreach($materials as $m)
                        <option value="{{ $m->id }}" data-available-stock="{{ $materialStockMap[$m->id] ?? 0 }}" data-uom-id="{{ $m->base_uom_id }}" data-uom-code="{{ $m->baseUom->uom_code ?? '' }}">{{ $m->name }} ({{ $m->material_code }})</option>
                    @endforeach
                </select>
            </td>
            <td>
                <div class="input-group input-group-sm">
                    <input type="number" step="0.0001" name="items[${prIdx}][available_stock]" class="form-control bg-light pr-avail-input" value="0" readonly>
                    <span class="input-group-text pr-avail-uom">-</span>
                </div>
            </td>
            <td><input type="number" step="0.001" min="0.001" name="items[${prIdx}][quantity]" data-uom-qty class="form-control form-control-sm" required placeholder="Qty to order"></td>
            <td>
                <select name="items[${prIdx}][uom_id]" class="form-select form-select-sm uom-select" required>
                    @foreach($uoms as $u)
                        <option value="{{ $u->id }}" data-uom-precision="{{ $u->decimal_precision ?? 2 }}">{{ $u->display_label }}</option>
                    @endforeach
                </select>
            </td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger" onclick="this.closest('tr').remove()"><i class="bi bi-trash"></i></button></td>
        `;
        body.appendChild(tr);
        prIdx++;
    };
})();
</script>
@endsection