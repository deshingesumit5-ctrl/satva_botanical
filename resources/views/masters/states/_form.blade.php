@php
    $isEdit = isset($state) && $state->exists;
    $deps = $dependencies ?? ['total' => 0, 'active_registrations' => 0, 'pending_documents' => 0, 'breakdown' => []];
    $isReferenced = $isEdit && (($deps['total'] ?? 0) > 0);
    $allowCodeEdit = !$isEdit || (($canEditGstCode ?? false) && (!$isReferenced || ($canOverride ?? false)));
    $selectedType = old('state_type', $isEdit ? $state->state_type : 'STATE');
    $selectedStatus = old('status', $isEdit ? $state->status : 'Active');
@endphp

@if($isEdit && $isReferenced)
    <div class="alert alert-warning small mb-3">
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Dependency Warning</div>
        <div>
            This state is currently referenced ({{ $deps['total'] }} total link(s);
            Active Registrations: {{ $deps['active_registrations'] }},
            Open/Pending Documents: {{ $deps['pending_documents'] }}).
            @if(!($canEditGstCode ?? false) || !($canOverride ?? false))
                GST State Code is read-only. Controlled correction requires both <strong>Edit GST State Code</strong> and <strong>Override</strong> permissions.
            @else
                Changing the GST State Code updates this master only and will not rewrite stored document snapshots; an Override reason is mandatory.
            @endif
        </div>
    </div>
@elseif($isEdit && !($canEditGstCode ?? false))
    <div class="alert alert-info small mb-3">
        <i class="bi bi-lock me-1"></i>Editing the GST State Code requires the <strong>Edit GST State Code</strong> permission.
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label">State ID</label>
        <input type="text" class="form-control bg-light" value="{{ $isEdit ? $state->id : 'System Generated' }}" readonly disabled>
    </div>
    <div class="col-md-8">
        <label class="form-label required">State Name</label>
        <input type="text" name="state_name" class="form-control @error('state_name') is-invalid @enderror"
            value="{{ old('state_name', $isEdit ? $state->state_name : '') }}" required maxlength="150"
            placeholder="e.g. Maharashtra">
        @error('state_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label required">GST State Code</label>
        <input type="text" name="gst_state_code" id="stateGstCodeInput"
            class="form-control @error('gst_state_code') is-invalid @enderror"
            value="{{ old('gst_state_code', $isEdit ? $state->gst_state_code : '') }}"
            data-original-code="{{ $isEdit ? $state->gst_state_code : '' }}"
            required maxlength="10" placeholder="e.g. 07, 27"
            {{ $allowCodeEdit ? '' : 'readonly' }}>
        <div class="form-text small">Leading zeros preserved (e.g. 01, 07).</div>
        @error('gst_state_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4">
        <label class="form-label required">State Type</label>
        <select name="state_type" class="form-select @error('state_type') is-invalid @enderror" required>
            @foreach($stateTypes as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" {{ $selectedType === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
            @endforeach
        </select>
        @error('state_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-4">
        <label class="form-label required">Status</label>
        <select name="status" class="form-select @error('status') is-invalid @enderror" data-keep-select="1" required>
            <option value="Active" {{ $selectedStatus === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ $selectedStatus === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@if($isEdit && $isReferenced && $allowCodeEdit)
    <div class="mb-3" id="stateOverrideReasonWrap" style="{{ old('gst_state_code') && old('gst_state_code') !== $state->gst_state_code ? '' : 'display:none;' }}">
        <label class="form-label required text-warning-emphasis">Override Reason (Mandatory for Referenced GST State Code Correction)</label>
        <input type="text" name="override_reason" id="stateOverrideReasonInput"
            class="form-control @error('override_reason') is-invalid @enderror"
            value="{{ old('override_reason') }}" maxlength="500"
            placeholder="Reason for overriding GST State Code on a referenced state">
        @error('override_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <script>
        (function () {
            const inp = document.getElementById('stateGstCodeInput');
            const wrap = document.getElementById('stateOverrideReasonWrap');
            const rsn = document.getElementById('stateOverrideReasonInput');
            if (!inp || !wrap) return;
            const orig = (inp.dataset.originalCode || '').trim();
            inp.addEventListener('input', function () {
                const changed = inp.value.trim() !== orig;
                wrap.style.display = changed ? '' : 'none';
                if (rsn) rsn.required = changed;
            });
        })();
    </script>
@endif

<div class="mb-2">
    <label class="form-label">Remarks</label>
    <textarea name="remarks" class="form-control @error('remarks') is-invalid @enderror" rows="2" maxlength="1000"
        placeholder="Optional remarks">{{ old('remarks', $isEdit ? $state->remarks : '') }}</textarea>
    @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
