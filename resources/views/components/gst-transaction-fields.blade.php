@php
    $dir = $direction ?? 'purchase';
    $widgetId = $widgetId ?? ('gstTxnWidget_' . uniqid());
    $companyRegs = $companyRegistrations ?? \App\Models\CompanyGstRegistration::with('state')->where('status', 'Active')->orderByDesc('is_default')->orderBy('id')->get();
    $defaultCompanyRegId = old('company_gst_registration_id', $selectedCompanyRegId ?? ($companyRegs->first()?->id ?? ''));
    $defaultPartyRegId = old('party_gst_registration_id', $selectedPartyRegId ?? '');
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($selectedPosStateId ?? null, true);
    $defaultPosStateId = old('place_of_supply_state_id', $selectedPosStateId ?? '');
    $isPosSpecial = $defaultPosStateId && ($allStates->firstWhere('id', (int) $defaultPosStateId)?->state_type === 'SPECIAL_REFERENCE');
@endphp

<div class="card border bg-light-subtle mb-3 gst-transaction-widget" id="{{ $widgetId }}"
    data-direction="{{ $dir }}"
    data-party-selector="{{ $partySelectSelector }}"
    data-party-regs='@json($partyRegistrationsByParty ?? [])'
    data-initial-party-reg="{{ $defaultPartyRegId }}">
    <div class="card-body py-2 px-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
            <span class="small fw-bold text-success"><i class="bi bi-calculator me-1"></i> GST Registration &amp; Tax Split Determination</span>
            <span class="badge bg-secondary-subtle text-secondary-emphasis gst-tax-preview-badge">Select registrations to preview tax type</span>
        </div>

        @if($errors->has('_general') || $errors->has('company_gst_registration_id') || $errors->has('party_gst_registration_id') || $errors->has('place_of_supply_state_id'))
            <div class="alert alert-danger py-2 small mb-2">
                {{ $errors->first('_general') ?: ($errors->first('company_gst_registration_id') ?: ($errors->first('party_gst_registration_id') ?: $errors->first('place_of_supply_state_id'))) }}
            </div>
        @endif

        <div class="row g-2">
            <div class="{{ $dir === 'sales' ? 'col-md-4' : 'col-md-6' }}">
                <label class="form-label small fw-semibold mb-1 required">Company GST Registration</label>
                <select name="company_gst_registration_id" class="form-select form-select-sm gst-company-reg-select">
                    @if($companyRegs->isEmpty())
                        <option value="">No active Company GST Registration configured</option>
                    @else
                        @foreach($companyRegs as $creg)
                            <option value="{{ $creg->id }}"
                                data-state-code="{{ $creg->state?->gst_state_code ?? '' }}"
                                data-state-name="{{ $creg->state?->state_name ?? '' }}"
                                {{ (string) $defaultCompanyRegId === (string) $creg->id ? 'selected' : '' }}>
                                {{ $creg->gstin }} — {{ $creg->state?->display_label ?? 'No State' }}{{ $creg->is_default ? ' (Default)' : '' }}
                            </option>
                        @endforeach
                    @endif
                </select>
            </div>

            <div class="{{ $dir === 'sales' ? 'col-md-4' : 'col-md-6' }}">
                <label class="form-label small fw-semibold mb-1 required">{{ $partyLabel ?? 'Partner' }} GST Registration</label>
                <select name="party_gst_registration_id" class="form-select form-select-sm gst-party-reg-select">
                    <option value="">Select {{ $partyLabel ?? 'Partner' }} GST Registration</option>
                </select>
                <div class="small text-danger mt-1 d-none gst-no-reg-warning">
                    No active GST registration found for selected {{ strtolower($partyLabel ?? 'partner') }}.
                </div>
            </div>

            @if($dir === 'sales')
                <div class="col-md-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <label class="form-label small fw-semibold mb-1 required">Place of Supply State</label>
                        <div class="form-check mb-1">
                            <input class="form-check-input state-special-toggle" type="checkbox" id="{{ $widgetId }}_posSpecial"
                                data-target-select="#{{ $widgetId }}_posSelect" {{ $isPosSpecial ? 'checked' : '' }}>
                            <label class="form-check-label small text-muted" for="{{ $widgetId }}_posSpecial">Special ref</label>
                        </div>
                    </div>
                    <select name="place_of_supply_state_id" id="{{ $widgetId }}_posSelect" class="form-select form-select-sm gst-pos-state-select">
                        <option value="">Auto from Customer GSTIN State</option>
                        @foreach($allStates as $st)
                            <option value="{{ $st->id }}"
                                data-state-code="{{ $st->gst_state_code }}"
                                data-state-name="{{ $st->state_name }}"
                                data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                                {{ (string) $defaultPosStateId === (string) $st->id ? 'selected' : '' }}>
                                {{ $st->display_label }}@if($st->status !== 'Active') (Inactive)@endif
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
    </div>
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.gst-transaction-widget').forEach(function (widget) {
        const dir = widget.getAttribute('data-direction') || 'purchase';
        const partySelector = widget.getAttribute('data-party-selector');
        const form = widget.closest('form');
        const partyEl = form ? form.querySelector(partySelector) : document.querySelector(partySelector);
        const companySelect = widget.querySelector('.gst-company-reg-select');
        const partyRegSelect = widget.querySelector('.gst-party-reg-select');
        const posSelect = widget.querySelector('.gst-pos-state-select');
        const badge = widget.querySelector('.gst-tax-preview-badge');
        const noRegWarn = widget.querySelector('.gst-no-reg-warning');
        let partyRegs = {};
        try {
            partyRegs = JSON.parse(widget.getAttribute('data-party-regs') || '{}');
        } catch (e) {
            partyRegs = {};
        }

        function updatePreview() {
            const coOpt = companySelect ? companySelect.options[companySelect.selectedIndex] : null;
            const coCode = coOpt ? (coOpt.getAttribute('data-state-code') || '') : '';
            let targetCode = '';
            let targetLabel = '';

            if (dir === 'sales' && posSelect && posSelect.value) {
                const posOpt = posSelect.options[posSelect.selectedIndex];
                targetCode = posOpt ? (posOpt.getAttribute('data-state-code') || '') : '';
                targetLabel = posOpt ? (posOpt.getAttribute('data-state-name') || '') : '';
            } else if (partyRegSelect && partyRegSelect.value) {
                const pOpt = partyRegSelect.options[partyRegSelect.selectedIndex];
                targetCode = pOpt ? (pOpt.getAttribute('data-state-code') || '') : '';
                targetLabel = pOpt ? (pOpt.getAttribute('data-state-name') || '') : '';
            }

            if (!coCode || !targetCode) {
                badge.className = 'badge bg-warning-subtle text-warning-emphasis gst-tax-preview-badge';
                badge.textContent = !coCode ? 'Company GST Registration missing' : 'Select active party GST registration';
                return;
            }

            if (coCode === targetCode) {
                badge.className = 'badge bg-success-subtle text-success-emphasis gst-tax-preview-badge';
                badge.textContent = 'Intra-State (' + coCode + ' vs ' + targetCode + ' ' + targetLabel + ') → CGST + SGST';
            } else {
                badge.className = 'badge bg-info-subtle text-info-emphasis gst-tax-preview-badge';
                badge.textContent = 'Inter-State (' + coCode + ' vs ' + targetCode + ' ' + targetLabel + ') → IGST';
            }
        }

        function populatePartyRegistrations(initialId, syncPos) {
            if (!partyRegSelect) return;
            const partyId = partyEl ? String(partyEl.value || '') : '';
            const regs = partyId && partyRegs[partyId] ? partyRegs[partyId] : [];
            partyRegSelect.innerHTML = '';

            if (!partyId || regs.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = partyId ? 'No active GST registration on file' : 'Select partner first';
                partyRegSelect.appendChild(opt);
                if (noRegWarn) noRegWarn.classList.toggle('d-none', !partyId);
                updatePreview();
                return;
            }

            if (noRegWarn) noRegWarn.classList.add('d-none');
            let selectedRegId = initialId ? String(initialId) : '';
            if (!selectedRegId) {
                const def = regs.find(r => r.is_default) || regs[0];
                if (def) selectedRegId = String(def.id);
            }

            regs.forEach(function (r) {
                const opt = document.createElement('option');
                opt.value = String(r.id);
                opt.setAttribute('data-state-id', r.state_id || '');
                opt.setAttribute('data-state-code', r.state_code || '');
                opt.setAttribute('data-state-name', r.state_name || '');
                opt.textContent = r.gstin + ' — ' + (r.state_code ? (r.state_code + ' - ' + r.state_name) : 'No State') + (r.is_default ? ' (Default)' : '');
                if (String(r.id) === selectedRegId) opt.selected = true;
                partyRegSelect.appendChild(opt);
            });

            if (syncPos && dir === 'sales' && posSelect) {
                const selOpt = partyRegSelect.options[partyRegSelect.selectedIndex];
                const stId = selOpt ? selOpt.getAttribute('data-state-id') : '';
                if (stId) {
                    const matchPos = Array.from(posSelect.options).find(o => o.value === stId);
                    if (matchPos) {
                        matchPos.hidden = false;
                        matchPos.disabled = false;
                        posSelect.value = stId;
                    }
                }
            }
            updatePreview();
        }

        if (partyEl) {
            partyEl.addEventListener('change', function () {
                populatePartyRegistrations('', true);
            });
        }
        if (companySelect) {
            companySelect.addEventListener('change', updatePreview);
        }
        if (partyRegSelect) {
            partyRegSelect.addEventListener('change', function () {
                if (dir === 'sales' && posSelect) {
                    const opt = this.options[this.selectedIndex];
                    const stId = opt ? opt.getAttribute('data-state-id') : '';
                    if (stId) {
                        const matchPos = Array.from(posSelect.options).find(o => o.value === stId);
                        if (matchPos) {
                            matchPos.hidden = false;
                            matchPos.disabled = false;
                            posSelect.value = stId;
                        }
                    }
                }
                updatePreview();
            });
        }
        if (posSelect) {
            posSelect.addEventListener('change', updatePreview);
        }

        const initRegId = widget.getAttribute('data-initial-party-reg') || '';
        const shouldSyncPosOnInit = !(posSelect && posSelect.value);
        populatePartyRegistrations(initRegId, shouldSyncPosOnInit);
    });
});
</script>
@endonce
