@php
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($company->state_id ?? null, true);
    $selectedAddrStateId = old('state_id', $company->state_id ?? '');
    $isAddrSpecial = $selectedAddrStateId && ($allStates->firstWhere('id', (int) $selectedAddrStateId)?->state_type === 'SPECIAL_REFERENCE');
@endphp

@if($errors->any())
    <div class="alert alert-danger mb-3">
        <ul class="mb-0 small">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <label class="form-label required">Company Code</label>
        <input type="text" name="company_code" class="form-control text-uppercase" value="{{ old('company_code', $company->company_code ?? 'COMP-001') }}" required>
    </div>
    <div class="col-md-5">
        <label class="form-label required">Company Legal Name</label>
        <input type="text" name="company_name" class="form-control" value="{{ old('company_name', $company->company_name ?? '') }}" required>
    </div>
    <div class="col-md-2">
        <label class="form-label">Short Name</label>
        <input type="text" name="short_name" class="form-control" value="{{ old('short_name', $company->short_name ?? '') }}">
    </div>
    <div class="col-md-2">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
            <option value="Active" {{ old('status', $company->status ?? 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ old('status', $company->status ?? 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <label class="form-label">PAN</label>
        <input type="text" name="pan" class="form-control text-uppercase" value="{{ old('pan', $company->pan ?? '') }}" maxlength="10" placeholder="ABCDE1234F">
    </div>
    <div class="col-md-3">
        <label class="form-label">CIN No</label>
        <input type="text" name="cin_no" class="form-control text-uppercase" value="{{ old('cin_no', $company->cin_no ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label">Ayush / Drug License</label>
        <input type="text" name="drug_license_no" class="form-control" value="{{ old('drug_license_no', $company->drug_license_no ?? '') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label">Primary GSTIN</label>
        <input type="text" class="form-control bg-light" value="{{ $company->gstin ?? 'Synced from Default Reg.' }}" readonly>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label">Contact Person</label>
        <input type="text" name="contact_person" class="form-control" value="{{ old('contact_person', $company->contact_person ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label">Contact Number</label>
        <input type="text" name="contact_number" class="form-control" value="{{ old('contact_number', $company->contact_number ?? '') }}">
    </div>
    <div class="col-md-4">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" value="{{ old('email', $company->email ?? '') }}">
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label">Registered Office Address</label>
        <textarea name="address" class="form-control" rows="2">{{ old('address', $company->address ?? '') }}</textarea>
    </div>
    <div class="col-md-6">
        <label class="form-label">Communication Address</label>
        <textarea name="communication_address" class="form-control" rows="2">{{ old('communication_address', $company->communication_address ?? '') }}</textarea>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <label class="form-label">Country</label>
        <input type="text" name="country" class="form-control" value="{{ old('country', $company->country ?? 'India') }}">
    </div>
    <div class="col-md-4">
        <div class="d-flex justify-content-between align-items-center">
            <label class="form-label mb-1">Registered State</label>
            <div class="form-check mb-1">
                <input class="form-check-input state-special-toggle" type="checkbox" id="compMasterSpecialToggle"
                    data-target-select="#companyMasterStateSelect" {{ $isAddrSpecial ? 'checked' : '' }}>
                <label class="form-check-label small text-muted" for="compMasterSpecialToggle">Special ref</label>
            </div>
        </div>
        <select name="state_id" id="companyMasterStateSelect" class="form-select">
            <option value="">Select Address State</option>
            @foreach($allStates as $st)
                <option value="{{ $st->id }}" data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                    {{ (string) $selectedAddrStateId === (string) $st->id ? 'selected' : '' }}>
                    {{ $st->display_label }}@if($st->status !== 'Active') (Inactive)@endif
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">City</label>
        <input type="text" name="city" class="form-control" value="{{ old('city', $company->city ?? '') }}">
    </div>
    <div class="col-md-2">
        <label class="form-label">Pincode</label>
        <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $company->pincode ?? '') }}">
    </div>
</div>

@include('components.gst-registrations-repeater', [
    'title' => 'Company GST Registrations',
    'fieldPrefix' => 'gst_registrations',
    'widgetId' => 'companyMasterGstWidget',
    'gstRegistered' => $company->gst_registered ?? false,
    'registrations' => $company->gstRegistrations ?? collect(),
])
