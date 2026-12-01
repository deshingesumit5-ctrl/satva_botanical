@php
    $isEdit = isset($supplier) && $supplier->exists;
    $uid = $isEdit ? 'edit_' . $supplier->id : 'create';
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($isEdit ? $supplier->state_id : null, true);
    $currentStateId = old('state_id', $isEdit ? $supplier->state_id : '');
    $currentStateCode = old('registered_address.state_code', optional($allStates->firstWhere('id', (int) $currentStateId))->gst_state_code ?? ($regAddr?->state_code ?? ''));
    $isAddrSpecial = $currentStateId && ($allStates->firstWhere('id', (int) $currentStateId)?->state_type === 'SPECIAL_REFERENCE');
    $selectedKeys = old('products', $isEdit ? $supplier->items->map(fn ($it) => $it->selection_key)->all() : []);
    $selectedKeys = (array) $selectedKeys;
    $productsBoxId = 'supplierProductsBox_' . $uid;
    $accountTypes = ['Current', 'Savings', 'Cash Credit', 'Overdraft', 'Other'];
    $supTypes = $supplierTypes ?? \App\Models\SystemSetting::supplierTypes();
    $busTypes = $businessTypes ?? \App\Models\SystemSetting::businessTypes();
    $payTermsOpts = $paymentTermsOptions ?? \App\Models\SystemSetting::paymentTermsOptions();

    $regAddr = $isEdit ? $supplier->addresses->firstWhere('address_type', 'Registered') : null;
    $commAddr = $isEdit ? $supplier->addresses->firstWhere('address_type', 'Communication') : null;
    $commSameAsReg = old('communication_address.same_as_registered', $commAddr ? ($commAddr->same_as_registered ? '1' : '0') : '1');
    $commStateId = old('communication_address.state_id', $commAddr?->state_id ?? '');
    $commStateCode = old('communication_address.state_code', optional($allStates->firstWhere('id', (int) $commStateId))->gst_state_code ?? ($commAddr?->state_code ?? ''));

    $term = $isEdit ? $supplier->commercialTerms->firstWhere('status', 'Active') : null;

    $bankRows = old('bank_accounts');
    if (!is_array($bankRows)) {
        if ($isEdit && $supplier->bankDetails->isNotEmpty()) {
            $bankRows = $supplier->bankDetails->map(fn ($b) => [
                'id' => $b->id,
                'account_holder_name' => $b->account_holder_name,
                'bank_name' => $b->bank_name,
                'branch_name' => $b->branch_name,
                'branch_city' => $b->branch_city,
                'account_number' => $b->decrypted_account_number,
                'confirm_account_number' => $b->decrypted_account_number,
                'ifsc_code' => $b->ifsc_code,
                'micr_code' => $b->micr_code,
                'account_type' => $b->account_type ?: 'Current',
                'bank_address' => $b->bank_address,
                'is_default' => $b->is_default,
                'status' => $b->status,
            ])->values()->all();
        } else {
            $bankRows = [];
        }
    }
    $currSupStatus = old('supplier_status', $isEdit ? ($supplier->supplier_status ?: $supplier->status) : 'Active');
@endphp

<input type="hidden" name="has_supplier_form" value="1">

<!-- Live Duplicate Warning Banner -->
<div id="supplierDuplicateBanner_{{ $uid }}" class="alert alert-warning d-none mb-3">
    <div class="fw-bold"><i class="bi bi-exclamation-triangle me-1"></i> Potential Duplicate Supplier Warning</div>
    <ul class="mb-0 mt-1 small" id="supplierDuplicateList_{{ $uid }}"></ul>
</div>

<!-- 1. BASIC DETAILS -->
<h6 class="fw-bold text-success small mb-3"><i class="bi bi-building me-1"></i> Basic Identification & Contact</h6>
<div class="row g-3 mb-4">
    <div class="col-md-3 col-12">
        <label class="form-label">Supplier Code</label>
        @if($isEdit)
            <input type="text" class="form-control bg-light fw-bold" value="{{ $supplier->code }}" readonly disabled>
        @else
            <input type="text" name="code" class="form-control text-uppercase @error('code') is-invalid @enderror"
                value="{{ old('code', $nextCode ?? '') }}"
                placeholder="Auto-generated if blank" {{ !empty($allowManualCode) ? '' : 'readonly' }}>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>

    <div class="col-md-5 col-12">
        <label class="form-label required">Supplier Legal / Business Name</label>
        <input type="text" name="name" class="form-control sup-dup-watch @error('name') is-invalid @enderror"
            data-dup-field="name" value="{{ old('name', $isEdit ? $supplier->name : '') }}" required placeholder="Legal / Company Name">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Supplier Display Name</label>
        <input type="text" name="display_name" class="form-control @error('display_name') is-invalid @enderror"
            value="{{ old('display_name', $isEdit ? $supplier->display_name : '') }}" placeholder="Display name on transactions">
        @error('display_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Supplier Type</label>
        <select name="supplier_type" class="form-select @error('supplier_type') is-invalid @enderror">
            <option value="">Select Supplier Type</option>
            @foreach($supTypes as $st)
                <option value="{{ $st }}" {{ old('supplier_type', $isEdit ? $supplier->supplier_type : '') === $st ? 'selected' : '' }}>{{ $st }}</option>
            @endforeach
        </select>
        @error('supplier_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Business Type</label>
        <select name="business_type" class="form-select @error('business_type') is-invalid @enderror">
            <option value="">Select Business Type</option>
            @foreach($busTypes as $bt)
                <option value="{{ $bt }}" {{ old('business_type', $isEdit ? $supplier->business_type : '') === $bt ? 'selected' : '' }}>{{ $bt }}</option>
            @endforeach
        </select>
        @error('business_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">PAN Number</label>
        <input type="text" name="pan" class="form-control text-uppercase sup-dup-watch @error('pan') is-invalid @enderror"
            data-dup-field="pan" value="{{ old('pan', $isEdit ? $supplier->pan : '') }}" placeholder="ABCDE1234F" maxlength="10">
        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Supplier Status</label>
        <select name="supplier_status" data-keep-select="1" class="form-select @error('supplier_status') is-invalid @enderror" required>
            @foreach(['Active', 'Draft', 'Pending Approval', 'Inactive', 'Blocked'] as $ss)
                <option value="{{ $ss }}" {{ $currSupStatus === $ss ? 'selected' : '' }}>{{ $ss }}</option>
            @endforeach
        </select>
        @error('supplier_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Primary Contact Person</label>
        <input type="text" name="contact_person" class="form-control @error('contact_person') is-invalid @enderror"
            value="{{ old('contact_person', $isEdit ? $supplier->contact_person : '') }}" required placeholder="Contact Name">
        @error('contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" class="form-control" value="{{ old('designation', $isEdit ? $supplier->designation : '') }}" placeholder="e.g. Sales Director">
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label required">Primary Mobile No.</label>
        <input type="text" name="mobile" class="form-control sup-dup-watch @error('mobile') is-invalid @enderror"
            data-dup-field="mobile" value="{{ old('mobile', $isEdit ? $supplier->mobile : '') }}" required
            placeholder="10-digit mobile" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric">
        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Alternate Mobile No.</label>
        <input type="text" name="alternate_mobile" class="form-control @error('alternate_mobile') is-invalid @enderror"
            value="{{ old('alternate_mobile', $isEdit ? $supplier->alternate_mobile : '') }}" maxlength="10" pattern="[0-9]{10}" inputmode="numeric" placeholder="Optional">
        @error('alternate_mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Primary Email</label>
        <input type="email" name="email" class="form-control sup-dup-watch @error('email') is-invalid @enderror"
            data-dup-field="email" value="{{ old('email', $isEdit ? $supplier->email : '') }}" placeholder="vendor@domain.com">
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Alternate Email</label>
        <input type="email" name="alternate_email" class="form-control" value="{{ old('alternate_email', $isEdit ? $supplier->alternate_email : '') }}" placeholder="accounts@domain.com">
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Website</label>
        <input type="url" name="website" class="form-control" value="{{ old('website', $isEdit ? $supplier->website : '') }}" placeholder="https://...">
    </div>

    <div class="col-md-3 col-12">
        <label class="form-label">Opening Balance (₹)</label>
        <input type="number" step="0.01" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror"
            value="{{ old('opening_balance', $isEdit ? number_format((float) ($supplier->opening_balance ?? 0), 2, '.', '') : '0.00') }}">
        @error('opening_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label required">Supplied Products / Materials</label>
        <div class="position-relative supplier-products-picker" id="{{ $productsBoxId }}">
            <button type="button" class="form-select text-start d-flex align-items-center justify-content-between supplier-products-toggle @error('products') is-invalid @enderror"
                aria-expanded="false">
                <span class="text-truncate supplier-products-summary text-muted">Select Products / Materials</span>
            </button>
            <div class="supplier-products-chips d-flex flex-wrap gap-1 mt-1"></div>

            <div class="supplier-products-menu d-none position-absolute start-0 end-0 bg-white border rounded-3 shadow-sm p-2 mt-1"
                style="z-index: 1060; max-height: 240px; overflow-y: auto;">
                <input type="text" class="form-control form-control-sm mb-2 supplier-products-search" placeholder="Search materials or products...">

                @if(($materials ?? collect())->isNotEmpty())
                    <div class="small fw-bold text-uppercase text-muted px-1 mt-1 mb-1">Materials</div>
                    @foreach($materials as $mat)
                        @php
                            $val = 'material:' . $mat->id;
                            $label = $mat->name . ' (' . $mat->material_code . ')';
                        @endphp
                        <div class="form-check px-2 py-1 supplier-product-option" data-search="{{ strtolower($label) }}">
                            <input class="form-check-input supplier-product-cb ms-0 me-2" type="checkbox" name="products[]"
                                value="{{ $val }}" id="supProd_{{ $uid }}_m{{ $mat->id }}" data-label="{{ $label }}"
                                {{ in_array($val, $selectedKeys, true) ? 'checked' : '' }}>
                            <label class="form-check-label small text-capitalize" for="supProd_{{ $uid }}_m{{ $mat->id }}" style="cursor: pointer;">{{ $label }}</label>
                        </div>
                    @endforeach
                @endif

                @if(($products ?? collect())->isNotEmpty())
                    <div class="small fw-bold text-uppercase text-muted px-1 mt-2 mb-1">Products</div>
                    @foreach($products as $prod)
                        @php
                            $val = 'product:' . $prod->id;
                            $label = $prod->name . ' (' . $prod->product_code . ')';
                        @endphp
                        <div class="form-check px-2 py-1 supplier-product-option" data-search="{{ strtolower($label) }}">
                            <input class="form-check-input supplier-product-cb ms-0 me-2" type="checkbox" name="products[]"
                                value="{{ $val }}" id="supProd_{{ $uid }}_p{{ $prod->id }}" data-label="{{ $label }}"
                                {{ in_array($val, $selectedKeys, true) ? 'checked' : '' }}>
                            <label class="form-check-label small text-capitalize" for="supProd_{{ $uid }}_p{{ $prod->id }}" style="cursor: pointer;">{{ $label }}</label>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
        @error('products')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-6 col-12">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" class="form-control" rows="2" placeholder="Additional remarks">{{ old('remarks', $isEdit ? $supplier->remarks : '') }}</textarea>
    </div>
</div>

<!-- 2. ADDRESS MANAGEMENT -->
<div class="card border mb-4">
    <div class="card-header bg-light py-2">
        <h6 class="mb-0 fw-bold text-success"><i class="bi bi-geo-alt me-1"></i> Registered & Communication Addresses</h6>
    </div>
    <div class="card-body p-3">
        <div class="row g-3">
            <!-- Registered Address -->
            <div class="col-lg-6 border-end-lg">
                <div class="fw-bold small text-muted mb-2">Registered Address</div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label required small">Address Line 1</label>
                        <input type="text" name="registered_address[address_line_1]" id="regAddrLine1_{{ $uid }}"
                            class="form-control form-control-sm @error('address') is-invalid @enderror"
                            value="{{ old('registered_address.address_line_1', old('address', $regAddr?->address_line_1 ?? ($isEdit ? $supplier->address : ''))) }}" required>
                        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Address Line 2</label>
                        <input type="text" name="registered_address[address_line_2]" id="regAddrLine2_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.address_line_2', $regAddr?->address_line_2 ?? '') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Landmark</label>
                        <input type="text" name="registered_address[landmark]" id="regAddrLandmark_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.landmark', $regAddr?->landmark ?? ($isEdit ? $supplier->landmark : '')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Locality / Area</label>
                        <input type="text" name="registered_address[locality]" id="regAddrLocality_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.locality', $regAddr?->locality ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">City</label>
                        <input type="text" name="registered_address[city]" id="regAddrCity_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.city', $regAddr?->city ?? ($isEdit ? $supplier->city : '')) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">District</label>
                        <input type="text" name="registered_address[district]" id="regAddrDistrict_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.district', $regAddr?->district ?? '') }}">
                    </div>
                    <div class="col-md-5">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label required small mb-1">State</label>
                            <div class="form-check mb-1">
                                <input class="form-check-input state-special-toggle" type="checkbox" id="supAddrSpecial_{{ $uid }}"
                                    data-target-select="#supAddrState_{{ $uid }}" {{ $isAddrSpecial ? 'checked' : '' }}>
                                <label class="form-check-label small text-muted" for="supAddrSpecial_{{ $uid }}">Special</label>
                            </div>
                        </div>
                        <select name="state_id" id="supAddrState_{{ $uid }}" class="form-select form-select-sm @error('state_id') is-invalid @enderror" required>
                            <option value="">Select State</option>
                            @foreach($allStates as $st)
                                <option value="{{ $st->id }}" data-code="{{ $st->gst_state_code }}" data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                                    {{ (string) $currentStateId === (string) $st->id ? 'selected' : '' }}>
                                    {{ $st->display_label }}
                                </option>
                            @endforeach
                        </select>
                        @error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Code</label>
                        <input type="text" name="registered_address[state_code]" id="regAddrStateCode_{{ $uid }}" class="form-control form-control-sm bg-light text-center" value="{{ $currentStateCode }}" readonly>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Pincode</label>
                        <input type="text" name="registered_address[pincode]" id="regAddrPincode_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('registered_address.pincode', $regAddr?->pincode ?? ($isEdit ? $supplier->pincode : '')) }}" maxlength="10">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Country</label>
                        <input type="text" name="registered_address[country]" class="form-control form-control-sm bg-light" value="India" readonly>
                    </div>
                </div>
            </div>

            <!-- Communication Address -->
            <div class="col-lg-6">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold small text-muted">Communication Address</span>
                    <div class="form-check mb-0">
                        <input type="hidden" name="communication_address[same_as_registered]" value="0">
                        <input class="form-check-input" type="checkbox" name="communication_address[same_as_registered]" value="1"
                            id="commSameAsReg_{{ $uid }}" {{ $commSameAsReg ? 'checked' : '' }}>
                        <label class="form-check-label small fw-semibold" for="commSameAsReg_{{ $uid }}">Same as Registered Address</label>
                    </div>
                </div>
                <div class="row g-2" id="commAddrFields_{{ $uid }}">
                    <div class="col-12">
                        <label class="form-label small">Address Line 1</label>
                        <input type="text" name="communication_address[address_line_1]" id="commAddrLine1_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.address_line_1', $commAddr?->address_line_1 ?? '') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Address Line 2</label>
                        <input type="text" name="communication_address[address_line_2]" id="commAddrLine2_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.address_line_2', $commAddr?->address_line_2 ?? '') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Landmark</label>
                        <input type="text" name="communication_address[landmark]" id="commAddrLandmark_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.landmark', $commAddr?->landmark ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">Locality</label>
                        <input type="text" name="communication_address[locality]" id="commAddrLocality_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.locality', $commAddr?->locality ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">City</label>
                        <input type="text" name="communication_address[city]" id="commAddrCity_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.city', $commAddr?->city ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small">District</label>
                        <input type="text" name="communication_address[district]" id="commAddrDistrict_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.district', $commAddr?->district ?? '') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small">State</label>
                        <select name="communication_address[state_id]" id="commAddrState_{{ $uid }}" class="form-select form-select-sm">
                            <option value="">Select State</option>
                            @foreach($allStates as $st)
                                <option value="{{ $st->id }}" data-code="{{ $st->gst_state_code }}" {{ (string) $commStateId === (string) $st->id ? 'selected' : '' }}>{{ $st->display_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Code</label>
                        <input type="text" name="communication_address[state_code]" id="commAddrStateCode_{{ $uid }}" class="form-control form-control-sm bg-light text-center" value="{{ $commStateCode }}" readonly>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Pincode</label>
                        <input type="text" name="communication_address[pincode]" id="commAddrPincode_{{ $uid }}" class="form-control form-control-sm"
                            value="{{ old('communication_address.pincode', $commAddr?->pincode ?? '') }}" maxlength="10">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Country</label>
                        <input type="text" name="communication_address[country]" class="form-control form-control-sm bg-light" value="India" readonly>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 3. GST REGISTRATIONS (MULTI-STATE) -->
@include('components.gst-registrations-repeater', [
    'title' => 'Supplier GST Registrations',
    'fieldPrefix' => 'gst_registrations',
    'widgetId' => 'supplierGstWidget_' . $uid,
    'extendedSupplierFields' => true,
    'gstRegistered' => $isEdit ? ($supplier->gst_registered ?? false) : false,
    'registrations' => $isEdit ? ($supplier->gstRegistrations ?? collect()) : collect(),
])

<!-- 4. MULTIPLE BANK ACCOUNTS -->
<div class="card border mb-4" id="supplierBankCard_{{ $uid }}">
    <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
        <h6 class="mb-0 fw-bold text-success"><i class="bi bi-bank me-1"></i> Supplier Bank Details (Multiple Accounts)</h6>
        <button type="button" class="btn btn-sm btn-outline-success" id="addBankRowBtn_{{ $uid }}">
            <i class="bi bi-plus-lg me-1"></i> Add Bank Account
        </button>
    </div>
    <div class="card-body p-3">
        @if($errors->has('bank_accounts.*'))
            <div class="alert alert-danger py-2 small mb-2">{{ $errors->first('bank_accounts.*') }}</div>
        @endif
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="min-width: 150px;">Account Holder</th>
                        <th style="min-width: 140px;">Bank Name</th>
                        <th style="min-width: 145px;">Account No.</th>
                        <th style="min-width: 145px;">Confirm Account No.</th>
                        <th style="min-width: 120px;">IFSC Code</th>
                        <th style="min-width: 110px;">Branch</th>
                        <th style="min-width: 110px;">Type</th>
                        <th style="width: 70px;" class="text-center">Default</th>
                        <th style="width: 55px;">Action</th>
                    </tr>
                </thead>
                <tbody id="bankTbody_{{ $uid }}">
                    @foreach($bankRows as $bIdx => $b)
                        <tr class="bank-row">
                            <td>
                                @if(!empty($b['id']))<input type="hidden" name="bank_accounts[{{ $bIdx }}][id]" value="{{ $b['id'] }}">@endif
                                <input type="text" name="bank_accounts[{{ $bIdx }}][account_holder_name]" class="form-control form-control-sm" value="{{ $b['account_holder_name'] ?? '' }}" placeholder="Holder Name">
                            </td>
                            <td><input type="text" name="bank_accounts[{{ $bIdx }}][bank_name]" class="form-control form-control-sm" value="{{ $b['bank_name'] ?? '' }}" placeholder="Bank Name"></td>
                            <td><input type="text" name="bank_accounts[{{ $bIdx }}][account_number]" class="form-control form-control-sm" value="{{ $b['account_number'] ?? '' }}" maxlength="18" inputmode="numeric"></td>
                            <td><input type="text" name="bank_accounts[{{ $bIdx }}][confirm_account_number]" class="form-control form-control-sm" value="{{ $b['confirm_account_number'] ?? ($b['account_number'] ?? '') }}" maxlength="18" inputmode="numeric"></td>
                            <td><input type="text" name="bank_accounts[{{ $bIdx }}][ifsc_code]" class="form-control form-control-sm text-uppercase" value="{{ $b['ifsc_code'] ?? '' }}" maxlength="11"></td>
                            <td><input type="text" name="bank_accounts[{{ $bIdx }}][branch_name]" class="form-control form-control-sm" value="{{ $b['branch_name'] ?? '' }}"></td>
                            <td>
                                <select name="bank_accounts[{{ $bIdx }}][account_type]" class="form-select form-select-sm">
                                    @foreach($accountTypes as $at)
                                        <option value="{{ $at }}" {{ ($b['account_type'] ?? 'Current') === $at ? 'selected' : '' }}>{{ $at }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="text-center">
                                <input type="radio" class="form-check-input bank-default-radio" name="bank_default_radio" value="{{ $bIdx }}" {{ !empty($b['is_default']) ? 'checked' : '' }}>
                                <input type="hidden" class="bank-default-hidden" name="bank_accounts[{{ $bIdx }}][is_default]" value="{{ !empty($b['is_default']) ? '1' : '0' }}">
                            </td>
                            <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger remove-bank-row"><i class="bi bi-trash"></i></button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <template id="bankRowTpl_{{ $uid }}">
        <tr class="bank-row">
            <td><input type="text" name="bank_accounts[__BIDX__][account_holder_name]" class="form-control form-control-sm" placeholder="Holder Name"></td>
            <td><input type="text" name="bank_accounts[__BIDX__][bank_name]" class="form-control form-control-sm" placeholder="Bank Name"></td>
            <td><input type="text" name="bank_accounts[__BIDX__][account_number]" class="form-control form-control-sm" maxlength="18" inputmode="numeric" placeholder="9-18 digits"></td>
            <td><input type="text" name="bank_accounts[__BIDX__][confirm_account_number]" class="form-control form-control-sm" maxlength="18" inputmode="numeric" placeholder="Re-enter"></td>
            <td><input type="text" name="bank_accounts[__BIDX__][ifsc_code]" class="form-control form-control-sm text-uppercase" maxlength="11" placeholder="HDFC0001234"></td>
            <td><input type="text" name="bank_accounts[__BIDX__][branch_name]" class="form-control form-control-sm" placeholder="Branch"></td>
            <td>
                <select name="bank_accounts[__BIDX__][account_type]" class="form-select form-select-sm">
                    @foreach($accountTypes as $at)<option value="{{ $at }}">{{ $at }}</option>@endforeach
                </select>
            </td>
            <td class="text-center">
                <input type="radio" class="form-check-input bank-default-radio" name="bank_default_radio" value="__BIDX__">
                <input type="hidden" class="bank-default-hidden" name="bank_accounts[__BIDX__][is_default]" value="0">
            </td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-icon btn-outline-danger remove-bank-row"><i class="bi bi-trash"></i></button></td>
        </tr>
    </template>
</div>

<!-- 5. COMMERCIAL & PAYMENT TERMS -->
<div class="card border mb-4">
    <div class="card-header bg-light py-2">
        <h6 class="mb-0 fw-bold text-success"><i class="bi bi-file-earmark-ruled me-1"></i> Commercial & Payment Terms</h6>
    </div>
    <div class="card-body p-3">
        <div class="row g-3">
            <div class="col-md-3 col-12">
                <label class="form-label">Payment Terms</label>
                <select name="commercial_terms[payment_terms]" class="form-select form-select-sm">
                    @foreach($payTermsOpts as $pt)
                        <option value="{{ $pt }}" {{ old('commercial_terms.payment_terms', $term?->payment_terms ?? ($isEdit ? $supplier->payment_terms : '30 Days Credit')) === $pt ? 'selected' : '' }}>{{ $pt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Credit Period (Days)</label>
                <input type="number" min="0" name="commercial_terms[credit_period_days]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.credit_period_days', $term?->credit_period_days ?? 30) }}">
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Credit Limit (₹)</label>
                <input type="number" step="0.01" min="0" name="commercial_terms[credit_limit]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.credit_limit', $term?->credit_limit ?? '') }}" placeholder="Optional">
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Advance Applicable</label>
                <select name="commercial_terms[advance_payment_applicable]" class="form-select form-select-sm">
                    <option value="0" {{ !old('commercial_terms.advance_payment_applicable', $term?->advance_payment_applicable) ? 'selected' : '' }}>No</option>
                    <option value="1" {{ old('commercial_terms.advance_payment_applicable', $term?->advance_payment_applicable) ? 'selected' : '' }}>Yes</option>
                </select>
            </div>
            <div class="col-md-3 col-12">
                <label class="form-label">Advance %</label>
                <input type="number" step="0.01" min="0" max="100" name="commercial_terms[advance_percentage]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.advance_percentage', $term?->advance_percentage ?? '') }}" placeholder="e.g. 25">
            </div>
            <div class="col-md-3 col-12">
                <label class="form-label">Payment Method Preference</label>
                <select name="commercial_terms[payment_method]" class="form-select form-select-sm">
                    <option value="">Select Method</option>
                    @foreach(['Bank Transfer', 'Cheque', 'UPI', 'Other'] as $pm)
                        <option value="{{ $pm }}" {{ old('commercial_terms.payment_method', $term?->payment_method ?? '') === $pm ? 'selected' : '' }}>{{ $pm }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Currency</label>
                <input type="text" name="commercial_terms[currency_code]" class="form-control form-control-sm" value="{{ old('commercial_terms.currency_code', $term?->currency_code ?? 'INR') }}">
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Lead Time (Days)</label>
                <input type="number" min="0" name="commercial_terms[standard_lead_time_days]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.standard_lead_time_days', $term?->standard_lead_time_days ?? '') }}">
            </div>
            <div class="col-md-2 col-12">
                <label class="form-label">Min Order Value (₹)</label>
                <input type="number" step="0.01" min="0" name="commercial_terms[minimum_order_value]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.minimum_order_value', $term?->minimum_order_value ?? '') }}">
            </div>
            <div class="col-md-3 col-12">
                <label class="form-label">Freight Responsibility</label>
                <select name="commercial_terms[freight_responsibility]" class="form-select form-select-sm">
                    <option value="">Select</option>
                    @foreach(['Supplier', 'Buyer', 'As Agreed'] as $fr)
                        <option value="{{ $fr }}" {{ old('commercial_terms.freight_responsibility', $term?->freight_responsibility ?? '') === $fr ? 'selected' : '' }}>{{ $fr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4 col-12">
                <label class="form-label">Purchase Contact Person</label>
                <input type="text" name="commercial_terms[purchase_contact_person]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.purchase_contact_person', $term?->purchase_contact_person ?? '') }}">
            </div>
            <div class="col-md-8 col-12">
                <label class="form-label">Delivery Terms</label>
                <input type="text" name="commercial_terms[delivery_terms]" class="form-control form-control-sm"
                    value="{{ old('commercial_terms.delivery_terms', $term?->delivery_terms ?? '') }}" placeholder="e.g. Door Delivery with CoA">
            </div>
        </div>
    </div>
</div>

<!-- 6. COMPLIANCE DOCUMENTS -->
<div class="card border mb-3">
    <div class="card-header bg-light py-2">
        <h6 class="mb-0 fw-bold text-success"><i class="bi bi-folder-check me-1"></i> Statutory & Compliance Documents (Optional)</h6>
    </div>
    <div class="card-body p-3">
        <div class="row g-2">
            <div class="col-md-3">
                <label class="form-label small">Document Type</label>
                <select name="documents[0][document_type]" class="form-select form-select-sm">
                    <option value="PAN Card">PAN Card</option>
                    <option value="GST Registration Certificate">GST Registration Certificate</option>
                    <option value="Cancelled Cheque">Cancelled Cheque</option>
                    <option value="Business Registration Certificate">Business Registration Certificate</option>
                    <option value="MSME / Udyam Certificate">MSME / Udyam Certificate</option>
                    <option value="Address Proof">Address Proof</option>
                    <option value="Other Documents">Other Documents</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">Document Number</label>
                <input type="text" name="documents[0][document_number]" class="form-control form-control-sm" placeholder="Optional">
            </div>
            <div class="col-md-2">
                <label class="form-label small">Expiry Date</label>
                <input type="date" name="documents[0][expiry_date]" class="form-control form-control-sm">
            </div>
            <div class="col-md-4">
                <label class="form-label small">Upload File</label>
                <input type="file" name="documents[0][file]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
            </div>
        </div>
    </div>
</div>

<script>
(function initSupplierForm_{{ $uid }}() {
    // 1. State code auto-fetch on Registered & Communication Addresses
    const regState = document.getElementById('supAddrState_{{ $uid }}');
    const regCode = document.getElementById('regAddrStateCode_{{ $uid }}');
    const commState = document.getElementById('commAddrState_{{ $uid }}');
    const commCode = document.getElementById('commAddrStateCode_{{ $uid }}');
    if (!regState) return;
    if (regState.dataset.supInit === '1') return;
    regState.dataset.supInit = '1';

    function updateRegStateCode() {
        const opt = regState?.options[regState.selectedIndex];
        if (regCode) regCode.value = opt?.dataset?.code || '';
    }
    function updateCommStateCode() {
        const opt = commState?.options[commState.selectedIndex];
        if (commCode) commCode.value = opt?.dataset?.code || '';
    }
    regState.addEventListener('change', updateRegStateCode);
    commState?.addEventListener('change', updateCommStateCode);
    updateRegStateCode();
    updateCommStateCode();

    // 2. Communication Address Same-As-Registered toggle
    const sameCb = document.getElementById('commSameAsReg_{{ $uid }}');
    const commBox = document.getElementById('commAddrFields_{{ $uid }}');
    function syncCommAddress() {
        const same = sameCb && sameCb.checked;
        if (same) {
            document.getElementById('commAddrLine1_{{ $uid }}').value = document.getElementById('regAddrLine1_{{ $uid }}').value;
            document.getElementById('commAddrLine2_{{ $uid }}').value = document.getElementById('regAddrLine2_{{ $uid }}').value;
            document.getElementById('commAddrLandmark_{{ $uid }}').value = document.getElementById('regAddrLandmark_{{ $uid }}').value;
            document.getElementById('commAddrLocality_{{ $uid }}').value = document.getElementById('regAddrLocality_{{ $uid }}').value;
            document.getElementById('commAddrCity_{{ $uid }}').value = document.getElementById('regAddrCity_{{ $uid }}').value;
            document.getElementById('commAddrDistrict_{{ $uid }}').value = document.getElementById('regAddrDistrict_{{ $uid }}').value;
            if (commState) commState.value = regState.value;
            document.getElementById('commAddrPincode_{{ $uid }}').value = document.getElementById('regAddrPincode_{{ $uid }}').value;
            updateCommStateCode();
            if (commCode && !commCode.value && regCode) commCode.value = regCode.value;
        }
        if (commBox) {
            commBox.style.opacity = same ? '0.65' : '1';
        }
    }
    sameCb?.addEventListener('change', syncCommAddress);
    ['regAddrLine1_{{ $uid }}', 'regAddrLine2_{{ $uid }}', 'regAddrLandmark_{{ $uid }}', 'regAddrLocality_{{ $uid }}', 'regAddrCity_{{ $uid }}', 'regAddrDistrict_{{ $uid }}', 'regAddrPincode_{{ $uid }}'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', function () {
            if (sameCb && sameCb.checked) syncCommAddress();
        });
    });
    regState.addEventListener('change', function () {
        if (sameCb && sameCb.checked) syncCommAddress();
    });
    syncCommAddress();

    // 3. Multiple Bank Accounts Repeater
    const bankTbody = document.getElementById('bankTbody_{{ $uid }}');
    const bankTpl = document.getElementById('bankRowTpl_{{ $uid }}');
    const addBankBtn = document.getElementById('addBankRowBtn_{{ $uid }}');
    let bankIdx = bankTbody ? bankTbody.querySelectorAll('.bank-row').length : 0;

    function syncBankDefaults() {
        if (!bankTbody) return;
        const rows = Array.from(bankTbody.querySelectorAll('.bank-row'));
        let hasDef = rows.some(r => r.querySelector('.bank-default-radio')?.checked);
        rows.forEach((r, i) => {
            const rad = r.querySelector('.bank-default-radio');
            const hid = r.querySelector('.bank-default-hidden');
            if (!hasDef && i === 0 && rad) { rad.checked = true; hasDef = true; }
            if (hid && rad) hid.value = rad.checked ? '1' : '0';
        });
    }
    bankTbody?.addEventListener('change', function (e) {
        if (e.target.classList.contains('bank-default-radio')) syncBankDefaults();
    });
    bankTbody?.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-bank-row');
        if (btn) { btn.closest('.bank-row')?.remove(); syncBankDefaults(); }
    });
    addBankBtn?.addEventListener('click', function () {
        const html = bankTpl.innerHTML.replace(/__BIDX__/g, String(bankIdx++));
        const tmp = document.createElement('tbody');
        tmp.innerHTML = html.trim();
        bankTbody.appendChild(tmp.firstElementChild);
        syncBankDefaults();
    });
    syncBankDefaults();

    // 4. Live Duplicate Supplier Check
    const dupBanner = document.getElementById('supplierDuplicateBanner_{{ $uid }}');
    const dupList = document.getElementById('supplierDuplicateList_{{ $uid }}');
    const checkUrl = "{{ route('masters.suppliers.check-duplicates') }}";
    const ignoreId = "{{ $isEdit ? $supplier->id : '' }}";

    function checkDuplicates() {
        const form = dupBanner?.closest('form');
        if (!form) return;
        const params = new URLSearchParams({
            ignore_id: ignoreId,
            name: form.querySelector('[name="name"]')?.value || '',
            pan: form.querySelector('[name="pan"]')?.value || '',
            mobile: form.querySelector('[name="mobile"]')?.value || '',
            email: form.querySelector('[name="email"]')?.value || '',
        });
        fetch(checkUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                const warnings = data.warnings || [];
                if (warnings.length > 0) {
                    dupList.innerHTML = warnings.map(w => `<li>${w}</li>`).join('');
                    dupBanner.classList.remove('d-none');
                } else {
                    dupBanner.classList.add('d-none');
                    dupList.innerHTML = '';
                }
            }).catch(() => {});
    }
    const supForm = dupBanner?.closest('form') || document;
    supForm.querySelectorAll('.sup-dup-watch').forEach(el => {
        el.addEventListener('blur', checkDuplicates);
    });
})();
</script>
