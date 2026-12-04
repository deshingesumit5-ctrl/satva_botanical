@php
    $prefix = $fieldPrefix ?? 'gst_registrations';
    $widgetId = $widgetId ?? ('gstRegWidget_' . uniqid());
    $extended = (bool) ($extendedSupplierFields ?? false);
    $statesRegular = \App\Models\StateMaster::dropdownOptions(null, false);
    $statesWithSpecial = \App\Models\StateMaster::dropdownOptions(null, true);
    $stateCodeMap = $statesWithSpecial->pluck('gst_state_code', 'id')->toArray();

    $initialRows = old($prefix);
    if (!is_array($initialRows)) {
        $initialRows = isset($registrations) ? collect($registrations)->map(function ($r) {
            return [
                'id' => $r->id,
                'gstin' => $r->gstin,
                'registration_type' => $r->registration_type ?? 'Regular',
                'state_id' => $r->state_id,
                'registration_address' => $r->registration_address,
                'gst_pincode' => $r->gst_pincode ?? '',
                'effective_date' => $r->effective_date ? \Carbon\Carbon::parse($r->effective_date)->format('Y-m-d') : '',
                'effective_from' => $r->effective_from ? \Carbon\Carbon::parse($r->effective_from)->format('Y-m-d') : ($r->effective_date ? \Carbon\Carbon::parse($r->effective_date)->format('Y-m-d') : ''),
                'effective_to' => $r->effective_to ? \Carbon\Carbon::parse($r->effective_to)->format('Y-m-d') : '',
                'status' => $r->status ?? 'Active',
                'gst_status' => $r->gst_status ?? ($r->status ?? 'Active'),
                'verification_status' => $r->verification_status ?? 'Pending',
                'remarks' => $r->remarks ?? '',
                'existing_certificate_path' => $r->certificate_path ?? '',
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
                        <th style="min-width: 200px;">GSTIN <span class="text-danger">*</span></th>
                        @if($extended)<th style="min-width: 130px;">Reg. Type</th>@endif
                        <th style="min-width: 230px;">GST Registration State <span class="text-danger">*</span></th>
                        <th style="min-width: 82px; width: 82px;">Code</th>
                        <th style="min-width: 215px;">Registration Address</th>
                        @if($extended)<th style="min-width: 105px;">Pincode</th>@endif
                        <th style="min-width: 145px;">{{ $extended ? 'Effective From' : 'Effective Date' }}</th>
                        @if($extended)<th style="min-width: 145px;">Effective To</th>@endif
                        <th style="min-width: 120px;">Status</th>
                        @if($extended)<th style="min-width: 130px;">Verification</th>@endif
                        @if($extended)<th style="min-width: 170px;">GST Certificate</th>@endif
                        <th style="min-width: 72px;" class="text-center">Default</th>
                        <th style="min-width: 60px;" class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody class="gst-reg-tbody">
                    @foreach($initialRows as $idx => $row)
                        @php
                            $rowStateId = !empty($row['state_id']) ? (int) $row['state_id'] : null;
                            $rowStateCode = $rowStateId && isset($stateCodeMap[$rowStateId]) ? $stateCodeMap[$rowStateId] : '';
                            $rowOptions = \App\Models\StateMaster::dropdownOptions($rowStateId, $includeSpecialDefault);
                            $gstinErr = $errors->first("{$prefix}.{$idx}.gstin");
                            $effFromVal = $row['effective_from'] ?? ($row['effective_date'] ?? '');
                            $rowGstStatus = $row['gst_status'] ?? ($row['status'] ?? 'Active');
                        @endphp
                        <tr class="gst-reg-row" data-row-index="{{ $idx }}">
                            <td>
                                @if(!empty($row['id']))
                                    <input type="hidden" name="{{ $prefix }}[{{ $idx }}][id]" value="{{ $row['id'] }}">
                                @endif
                                <input type="text" name="{{ $prefix }}[{{ $idx }}][gstin]"
                                    class="form-control form-control-sm text-uppercase gst-row-gstin {{ $gstinErr ? 'is-invalid' : '' }}"
                                    maxlength="15" value="{{ strtoupper($row['gstin'] ?? '') }}" placeholder="27AABCU9603R1ZM">
                                @if($gstinErr)<div class="invalid-feedback">{{ $gstinErr }}</div>@endif
                            </td>
                            @if($extended)
                                <td>
                                    <select name="{{ $prefix }}[{{ $idx }}][registration_type]" class="form-select form-select-sm">
                                        @foreach(['Regular', 'Composition', 'SEZ', 'Other'] as $rt)
                                            <option value="{{ $rt }}" {{ ($row['registration_type'] ?? 'Regular') === $rt ? 'selected' : '' }}>{{ $rt }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            @endif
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
                            @if($extended)
                                <td>
                                    <input type="text" name="{{ $prefix }}[{{ $idx }}][gst_pincode]"
                                        class="form-control form-control-sm" value="{{ $row['gst_pincode'] ?? '' }}" placeholder="Pincode" maxlength="10">
                                </td>
                                <td>
                                    <input type="date" name="{{ $prefix }}[{{ $idx }}][effective_from]"
                                        class="form-control form-control-sm" value="{{ $effFromVal }}">
                                </td>
                                <td>
                                    <input type="date" name="{{ $prefix }}[{{ $idx }}][effective_to]"
                                        class="form-control form-control-sm" value="{{ $row['effective_to'] ?? '' }}">
                                </td>
                                <td>
                                    <select name="{{ $prefix }}[{{ $idx }}][gst_status]" class="form-select form-select-sm">
                                        @foreach(['Active', 'Inactive', 'Expired', 'Cancelled', 'Suspended'] as $gs)
                                            <option value="{{ $gs }}" {{ $rowGstStatus === $gs ? 'selected' : '' }}>{{ $gs }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="{{ $prefix }}[{{ $idx }}][verification_status]" class="form-select form-select-sm">
                                        @foreach(['Pending', 'Verified', 'Not Verified', 'Failed'] as $vs)
                                            <option value="{{ $vs }}" {{ ($row['verification_status'] ?? 'Pending') === $vs ? 'selected' : '' }}>{{ $vs }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <input type="file" name="{{ $prefix }}[{{ $idx }}][certificate]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                                    @if(!empty($row['existing_certificate_path']))
                                        <input type="hidden" name="{{ $prefix }}[{{ $idx }}][existing_certificate_path]" value="{{ $row['existing_certificate_path'] }}">
                                        <small class="text-success d-block">Certificate on file</small>
                                    @endif
                                </td>
                            @else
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
                            @endif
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
            @if($extended)
                <td>
                    <select name="{{ $prefix }}[__IDX__][registration_type]" class="form-select form-select-sm">
                        <option value="Regular" selected>Regular</option>
                        <option value="Composition">Composition</option>
                        <option value="SEZ">SEZ</option>
                        <option value="Other">Other</option>
                    </select>
                </td>
            @endif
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
            @if($extended)
                <td><input type="text" name="{{ $prefix }}[__IDX__][gst_pincode]" class="form-control form-control-sm" placeholder="Pincode" maxlength="10"></td>
                <td><input type="date" name="{{ $prefix }}[__IDX__][effective_from]" class="form-control form-control-sm"></td>
                <td><input type="date" name="{{ $prefix }}[__IDX__][effective_to]" class="form-control form-control-sm"></td>
                <td>
                    <select name="{{ $prefix }}[__IDX__][gst_status]" class="form-select form-select-sm">
                        <option value="Active" selected>Active</option>
                        <option value="Inactive">Inactive</option>
                        <option value="Expired">Expired</option>
                        <option value="Cancelled">Cancelled</option>
                        <option value="Suspended">Suspended</option>
                    </select>
                </td>
                <td>
                    <select name="{{ $prefix }}[__IDX__][verification_status]" class="form-select form-select-sm">
                        <option value="Pending" selected>Pending</option>
                        <option value="Verified">Verified</option>
                        <option value="Not Verified">Not Verified</option>
                        <option value="Failed">Failed</option>
                    </select>
                </td>
                <td><input type="file" name="{{ $prefix }}[__IDX__][certificate]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png"></td>
            @else
                <td><input type="date" name="{{ $prefix }}[__IDX__][effective_date]" class="form-control form-control-sm"></td>
                <td>
                    <select name="{{ $prefix }}[__IDX__][status]" class="form-select form-select-sm">
                        <option value="Active" selected>Active</option>
                        <option value="Inactive">Inactive</option>
                    </select>
                </td>
            @endif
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

<script>
(function initGstRegistrationsRepeaters() {
    document.querySelectorAll('.gst-registrations-card').forEach(function (card) {
        if (card.dataset.gstInit === '1') return;
        card.dataset.gstInit = '1';
        const regToggle = card.querySelector('.gst-registered-toggle');
        const controls = card.querySelector('.gst-reg-controls');
        const body = card.querySelector('.gst-reg-body');
        const unregNote = card.querySelector('.gst-unregistered-note');
        const tbody = card.querySelector('.gst-reg-tbody');
        const template = card.querySelector('.gst-row-template');
        const addBtn = card.querySelector('.gst-add-row-btn');
        const specialToggle = card.querySelector('.gst-special-toggle');
        let stateCodeMap = {};
        try {
            stateCodeMap = JSON.parse(card.getAttribute('data-state-codes') || '{}') || {};
        } catch (e) {
            stateCodeMap = {};
        }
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

        function updateRowCode(row) {
            if (!row) return;
            const stateSelect = row.querySelector('.gst-row-state');
            const codeInput = row.querySelector('.gst-row-code');
            if (!stateSelect || !codeInput) return;
            const opt = stateSelect.options[stateSelect.selectedIndex];
            const val = stateSelect.value;
            let code = opt ? (opt.getAttribute('data-gst-code') || '') : '';
            if (!code && val && stateCodeMap[val]) {
                code = String(stateCodeMap[val]);
            }
            codeInput.value = code;
        }

        function bindRow(row) {
            const stateSelect = row.querySelector('.gst-row-state');
            const gstinInput = row.querySelector('.gst-row-gstin');
            const radio = row.querySelector('.gst-default-radio');
            const removeBtn = row.querySelector('.gst-remove-row-btn');

            if (stateSelect) {
                stateSelect.addEventListener('change', function () { updateRowCode(row); });
                updateRowCode(row);
            }

            if (gstinInput) {
                gstinInput.addEventListener('input', function () {
                    this.value = this.value.toUpperCase();
                    if (this.value.length >= 2 && stateSelect && !stateSelect.value) {
                        const prefix = this.value.substring(0, 2);
                        const match = Array.from(stateSelect.options).find(o => o.getAttribute('data-gst-code') === prefix && !o.hidden);
                        if (match) {
                            stateSelect.value = match.value;
                            updateRowCode(row);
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

        tbody.addEventListener('change', function (e) {
            if (e.target && e.target.classList.contains('gst-row-state')) {
                updateRowCode(e.target.closest('.gst-reg-row'));
            }
        });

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

    document.querySelectorAll('.state-special-toggle').forEach(function (cb) {
        if (cb.dataset.gstSpecialInit === '1') return;
        cb.dataset.gstSpecialInit = '1';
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
})();
</script>
