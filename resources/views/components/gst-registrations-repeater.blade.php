@php
    $prefix = $fieldPrefix ?? 'gst_registrations';
    $widgetId = $widgetId ?? ('gstRegWidget_' . uniqid());
    $statesRegular = \App\Models\StateMaster::dropdownOptions(null, false);
    $statesWithSpecial = \App\Models\StateMaster::dropdownOptions(null, true);
    $stateCodeMap = $statesWithSpecial->pluck('gst_state_code', 'id')->toArray();

    $initialRows = old($prefix);
    if (!is_array($initialRows)) {
        $initialRows = isset($registrations) ? collect($registrations)->map(function ($r) {
            return [
                'id' => $r->id,
                'gstin' => $r->gstin,
                'state_id' => $r->state_id,
                'registration_address' => $r->registration_address,
                'effective_date' => $r->effective_date ? \Carbon\Carbon::parse($r->effective_date)->format('Y-m-d') : '',
                'status' => $r->status ?? 'Active',
                'is_default' => (bool) ($r->is_default ?? false),
            ];
        })->values()->all() : [];
    }
    $isGstRegistered = old('gst_registered', isset($gstRegistered) ? ($gstRegistered ? '1' : '0') : (!empty($initialRows) ? '1' : '0'));
    $includeSpecialDefault = false;
    $specialIds = $statesWithSpecial->where('state_type', 'SPECIAL_REFERENCE')->pluck('id')->all();
    foreach ($initialRows as $row) {
        if (!empty($row['state_id']) && in_array((int) $row['state_id'], $specialIds, true)) {
            $includeSpecialDefault = true;
            break;
        }
    }
@endphp

<div class="card border mt-3 mb-3 gst-registrations-card" id="{{ $widgetId }}"
    data-state-codes='@json($stateCodeMap)'
    data-prefix="{{ $prefix }}">
    <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
        <div class="d-flex align-items-center gap-3">
            <h6 class="mb-0 fw-bold text-success"><i class="bi bi-receipt-cutoff me-1"></i> {{ $title ?? 'GST Registrations' }}</h6>
            <div class="form-check form-switch mb-0">
                <input type="hidden" name="gst_registered" value="0">
                <input class="form-check-input gst-registered-toggle" type="checkbox" name="gst_registered" value="1"
                    id="{{ $widgetId }}_regToggle" {{ $isGstRegistered ? 'checked' : '' }}>
                <label class="form-check-label small fw-semibold" for="{{ $widgetId }}_regToggle">GST Registered</label>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3 gst-reg-controls {{ $isGstRegistered ? '' : 'd-none' }}">
            <div class="form-check mb-0">
                <input class="form-check-input gst-special-toggle" type="checkbox" id="{{ $widgetId }}_special"
                    {{ $includeSpecialDefault ? 'checked' : '' }}>
                <label class="form-check-label small text-muted" for="{{ $widgetId }}_special">Include special reference entries</label>
            </div>
            <button type="button" class="btn btn-sm btn-outline-success gst-add-row-btn">
                <i class="bi bi-plus-lg me-1"></i> Add GST Registration
            </button>
        </div>
    </div>

    <div class="card-body p-3 gst-reg-body {{ $isGstRegistered ? '' : 'd-none' }}">
        <p class="text-muted small mb-2">
            GST registration state may differ from the physical/office address state. First 2 digits of each 15-character GSTIN must match the selected State Master's GST State Code.
        </p>

        @if($errors->has($prefix) || $errors->has($prefix . '.*'))
            <div class="alert alert-danger py-2 small mb-2">
                {{ $errors->first($prefix) ?: $errors->first($prefix . '.*') }}
            </div>
        @endif

        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="min-width: 175px;">GSTIN *</th>
                        <th style="min-width: 210px;">GST Registration State *</th>
                        <th style="width: 90px;">State Code</th>
                        <th style="min-width: 170px;">Registration Address</th>
                        <th style="width: 135px;">Effective Date</th>
                        <th style="width: 110px;">Status</th>
                        <th style="width: 75px;" class="text-center">Default</th>
                        <th style="width: 55px;" class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="gst-reg-tbody">
                    @foreach($initialRows as $idx => $row)
                        @php
                            $rowStateId = !empty($row['state_id']) ? (int) $row['state_id'] : null;
                            $rowStateCode = $rowStateId && isset($stateCodeMap[$rowStateId]) ? $stateCodeMap[$rowStateId] : '';
                            $rowOptions = \App\Models\StateMaster::dropdownOptions($rowStateId, $includeSpecialDefault);
                            $gstinErr = $errors->first("{$prefix}.{$idx}.gstin");
                        @endphp
                        <tr class="gst-reg-row" data-row-index="{{ $idx }}">
                            <td>
                                <input type="text" name="{{ $prefix }}[{{ $idx }}][gstin]"
                                    class="form-control form-control-sm text-uppercase gst-row-gstin {{ $gstinErr ? 'is-invalid' : '' }}"
                                    maxlength="15" value="{{ strtoupper($row['gstin'] ?? '') }}" placeholder="27AABCU9603R1ZM">
                                @if($gstinErr)<div class="invalid-feedback">{{ $gstinErr }}</div>@endif
                            </td>
                            <td>
                                <select name="{{ $prefix }}[{{ $idx }}][state_id]" class="form-select form-select-sm gst-row-state">
                                    <option value="">Select GST State</option>
                                    @foreach($rowOptions as $st)
                                        <option value="{{ $st->id }}" data-gst-code="{{ $st->gst_state_code }}"
                                            data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                                            {{ (string) $rowStateId === (string) $st->id ? 'selected' : '' }}>
                                            {{ $st->display_label }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm text-center bg-light gst-row-code"
                                    value="{{ $rowStateCode }}" readonly tabindex="-1">
                            </td>
                            <td>
                                <input type="text" name="{{ $prefix }}[{{ $idx }}][registration_address]"
                                    class="form-control form-control-sm" value="{{ $row['registration_address'] ?? '' }}" placeholder="Branch / Registration address">
                            </td>
                            <td>
                                <input type="date" name="{{ $prefix }}[{{ $idx }}][effective_date]"
                                    class="form-control form-control-sm" value="{{ $row['effective_date'] ?? '' }}">
                            </td>
                            <td>
                                <select name="{{ $prefix }}[{{ $idx }}][status]" class="form-select form-select-sm">
                                    <option value="Active" {{ ($row['status'] ?? 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
                                    <option value="Inactive" {{ ($row['status'] ?? 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                                </select>
                            </td>
                            <td class="text-center">
                                <input type="radio" class="form-check-input gst-default-radio"
                                    name="{{ $prefix }}_default_radio" value="{{ $idx }}"
                                    {{ !empty($row['is_default']) ? 'checked' : '' }}>
                                <input type="hidden" class="gst-default-hidden"
                                    name="{{ $prefix }}[{{ $idx }}][is_default]"
                                    value="{{ !empty($row['is_default']) ? '1' : '0' }}">
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-icon btn-outline-danger gst-remove-row-btn" title="Remove">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-body py-2 px-3 text-muted small gst-unregistered-note {{ $isGstRegistered ? 'd-none' : '' }}">
        Unregistered entity — mark "GST Registered" above to add one or more state GSTIN registrations.
    </div>

    <template class="gst-row-template">
        <tr class="gst-reg-row" data-row-index="__IDX__">
            <td>
                <input type="text" name="{{ $prefix }}[__IDX__][gstin]"
                    class="form-control form-control-sm text-uppercase gst-row-gstin" maxlength="15" placeholder="27AABCU9603R1ZM">
            </td>
            <td>
                <select name="{{ $prefix }}[__IDX__][state_id]" class="form-select form-select-sm gst-row-state">
                    <option value="">Select GST State</option>
                    @foreach($statesWithSpecial as $st)
                        <option value="{{ $st->id }}" data-gst-code="{{ $st->gst_state_code }}"
                            data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                            @if($st->state_type === 'SPECIAL_REFERENCE' && !$includeSpecialDefault) hidden data-hidden-special="1" @endif>
                            {{ $st->display_label }}
                        </option>
                    @endforeach
                </select>
            </td>
            <td><input type="text" class="form-control form-control-sm text-center bg-light gst-row-code" readonly tabindex="-1"></td>
            <td><input type="text" name="{{ $prefix }}[__IDX__][registration_address]" class="form-control form-control-sm" placeholder="Branch / Registration address"></td>
            <td><input type="date" name="{{ $prefix }}[__IDX__][effective_date]" class="form-control form-control-sm"></td>
            <td>
                <select name="{{ $prefix }}[__IDX__][status]" class="form-select form-select-sm">
                    <option value="Active" selected>Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </td>
            <td class="text-center">
                <input type="radio" class="form-check-input gst-default-radio" name="{{ $prefix }}_default_radio" value="__IDX__">
                <input type="hidden" class="gst-default-hidden" name="{{ $prefix }}[__IDX__][is_default]" value="0">
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-icon btn-outline-danger gst-remove-row-btn" title="Remove">
                    <i class="bi bi-trash"></i>
                </button>
            </td>
        </tr>
    </template>
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.gst-registrations-card').forEach(function (card) {
        const regToggle = card.querySelector('.gst-registered-toggle');
        const controls = card.querySelector('.gst-reg-controls');
        const body = card.querySelector('.gst-reg-body');
        const unregNote = card.querySelector('.gst-unregistered-note');
        const tbody = card.querySelector('.gst-reg-tbody');
        const template = card.querySelector('.gst-row-template');
        const addBtn = card.querySelector('.gst-add-row-btn');
        const specialToggle = card.querySelector('.gst-special-toggle');
        let nextIdx = tbody.querySelectorAll('.gst-reg-row').length;

        function syncDefaultRadios() {
            const rows = Array.from(tbody.querySelectorAll('.gst-reg-row'));
            let hasChecked = rows.some(r => r.querySelector('.gst-default-radio')?.checked);
            rows.forEach(function (r, idx) {
                const radio = r.querySelector('.gst-default-radio');
                const hidden = r.querySelector('.gst-default-hidden');
                if (!hasChecked && idx === 0 && radio) {
                    radio.checked = true;
                    hasChecked = true;
                }
                if (hidden && radio) {
                    hidden.value = radio.checked ? '1' : '0';
                }
            });
        }

        function syncSpecialVisibility() {
            const showSpecial = specialToggle ? specialToggle.checked : false;
            card.querySelectorAll('select.gst-row-state option[data-special="1"]').forEach(function (opt) {
                if (showSpecial || opt.selected) {
                    opt.hidden = false;
                    opt.disabled = false;
                } else {
                    opt.hidden = true;
                    opt.disabled = true;
                }
            });
        }

        function bindRow(row) {
            const stateSelect = row.querySelector('.gst-row-state');
            const codeInput = row.querySelector('.gst-row-code');
            const gstinInput = row.querySelector('.gst-row-gstin');
            const radio = row.querySelector('.gst-default-radio');
            const removeBtn = row.querySelector('.gst-remove-row-btn');

            function updateCode() {
                const opt = stateSelect ? stateSelect.options[stateSelect.selectedIndex] : null;
                if (codeInput) {
                    codeInput.value = opt ? (opt.getAttribute('data-gst-code') || '') : '';
                }
            }

            if (stateSelect) {
                stateSelect.addEventListener('change', updateCode);
                updateCode();
            }

            if (gstinInput) {
                gstinInput.addEventListener('input', function () {
                    this.value = this.value.toUpperCase();
                    if (this.value.length >= 2 && stateSelect && !stateSelect.value) {
                        const prefix = this.value.substring(0, 2);
                        const match = Array.from(stateSelect.options).find(o => o.getAttribute('data-gst-code') === prefix && !o.hidden);
                        if (match) {
                            stateSelect.value = match.value;
                            updateCode();
                        }
                    }
                });
            }

            if (radio) {
                radio.addEventListener('change', syncDefaultRadios);
            }

            if (removeBtn) {
                removeBtn.addEventListener('click', function () {
                    row.remove();
                    syncDefaultRadios();
                });
            }
        }

        function addRow() {
            const html = template.innerHTML.replace(/__IDX__/g, String(nextIdx++));
            const temp = document.createElement('tbody');
            temp.innerHTML = html.trim();
            const newRow = temp.firstElementChild;
            tbody.appendChild(newRow);
            bindRow(newRow);
            syncSpecialVisibility();
            syncDefaultRadios();
        }

        if (regToggle) {
            regToggle.addEventListener('change', function () {
                const enabled = this.checked;
                controls.classList.toggle('d-none', !enabled);
                body.classList.toggle('d-none', !enabled);
                unregNote.classList.toggle('d-none', enabled);
                if (enabled && tbody.querySelectorAll('.gst-reg-row').length === 0) {
                    addRow();
                }
            });
        }

        if (addBtn) {
            addBtn.addEventListener('click', addRow);
        }

        if (specialToggle) {
            specialToggle.addEventListener('change', syncSpecialVisibility);
        }

        tbody.querySelectorAll('.gst-reg-row').forEach(bindRow);
        syncSpecialVisibility();
        syncDefaultRadios();
    });

    // Global helper for single address State dropdown + "Include special reference entries" toggle
    document.querySelectorAll('.state-special-toggle').forEach(function (cb) {
        const targetSelector = cb.getAttribute('data-target-select');
        const select = document.querySelector(targetSelector);
        if (!select) return;
        function apply() {
            const show = cb.checked;
            Array.from(select.options).forEach(function (opt) {
                if (opt.getAttribute('data-special') === '1') {
                    const keepVisible = show || opt.selected;
                    opt.hidden = !keepVisible;
                    opt.disabled = !keepVisible;
                }
            });
        }
        cb.addEventListener('change', apply);
        apply();
    });
});
</script>
@endonce
