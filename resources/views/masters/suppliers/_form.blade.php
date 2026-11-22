@php
    $isEdit = isset($supplier) && $supplier->exists;
    $uid = $isEdit ? 'edit_' . $supplier->id : 'create';
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($isEdit ? $supplier->state_id : null, true);
    $currentStateId = old('state_id', $isEdit ? $supplier->state_id : '');
    $isAddrSpecial = $currentStateId && ($allStates->firstWhere('id', (int) $currentStateId)?->state_type === 'SPECIAL_REFERENCE');
    $selectedKeys = old('products', $isEdit ? $supplier->items->map(fn ($it) => $it->selection_key)->all() : []);
    $selectedKeys = (array) $selectedKeys;
    $moreOptionsId = 'supplierMoreOptions_' . $uid;
    $productsBoxId = 'supplierProductsBox_' . $uid;
    $accountTypes = ['Savings', 'Current', 'Cash Credit', 'Overdraft', 'Other'];
@endphp

<input type="hidden" name="has_supplier_form" value="1">

<div class="row g-3">
    <!-- Row 1 -->
    <div class="col-md-4 col-12">
        <label class="form-label required">Company Name</label>
        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
            value="{{ old('name', $isEdit ? $supplier->name : '') }}" required placeholder="Company Name">
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Name</label>
        <input type="text" name="contact_person" class="form-control @error('contact_person') is-invalid @enderror"
            value="{{ old('contact_person', $isEdit ? $supplier->contact_person : '') }}" required placeholder="Name">
        @error('contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Mobile No.</label>
        <input type="text" name="mobile" class="form-control @error('mobile') is-invalid @enderror"
            value="{{ old('mobile', $isEdit ? $supplier->mobile : '') }}" required
            placeholder="Contact Number" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric">
        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 2 -->
    <div class="col-md-4 col-12">
        <div class="d-flex justify-content-between align-items-center">
            <label class="form-label required mb-1">Address State</label>
            <div class="form-check mb-1">
                <input class="form-check-input state-special-toggle" type="checkbox" id="supAddrSpecial_{{ $uid }}"
                    data-target-select="#supAddrState_{{ $uid }}" {{ $isAddrSpecial ? 'checked' : '' }}>
                <label class="form-check-label small text-muted" for="supAddrSpecial_{{ $uid }}">Special ref</label>
            </div>
        </div>
        <select name="state_id" id="supAddrState_{{ $uid }}" class="form-select @error('state_id') is-invalid @enderror @error('state') is-invalid @enderror" required>
            <option value="">Select State</option>
            @foreach($allStates as $st)
                <option value="{{ $st->id }}" data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                    {{ (string) $currentStateId === (string) $st->id ? 'selected' : '' }}>
                    {{ $st->display_label }}@if($st->status !== 'Active') (Inactive)@endif
                </option>
            @endforeach
        </select>
        @error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @error('state')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Address</label>
        <textarea name="address" class="form-control @error('address') is-invalid @enderror" rows="2" required
            placeholder="Address">{{ old('address', $isEdit ? ($supplier->address ?? $supplier->address_line) : '') }}</textarea>
        @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Landmark</label>
        <textarea name="landmark" class="form-control @error('landmark') is-invalid @enderror" rows="2"
            placeholder="Landmark">{{ old('landmark', $isEdit ? $supplier->landmark : '') }}</textarea>
        @error('landmark')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 3 -->
    <div class="col-md-4 col-12">
        <label class="form-label required">Products</label>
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

    <div class="col-md-4 col-12">
        <label class="form-label">Primary GSTIN (Default)</label>
        <input type="text" class="form-control bg-light"
            value="{{ $isEdit ? ($supplier->gstin ?: 'Not Registered') : 'Managed below via GST Registrations' }}" readonly>
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Status</label>
        <select name="status" data-keep-select="1" class="form-select @error('status') is-invalid @enderror" required>
            <option value="Active" {{ old('status', $isEdit ? $supplier->status : 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
            <option value="Inactive" {{ old('status', $isEdit ? $supplier->status : 'Active') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
        </select>
        @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 4 -->
    <div class="col-md-4 col-12">
        <label class="form-label">PAN No</label>
        <input type="text" name="pan" class="form-control text-uppercase @error('pan') is-invalid @enderror"
            value="{{ old('pan', $isEdit ? $supplier->pan : '') }}" placeholder="PAN No" maxlength="10">
        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Opening Balance Amount</label>
        <input type="number" step="0.01" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror"
            value="{{ old('opening_balance', $isEdit ? number_format((float) ($supplier->opening_balance ?? 0), 2, '.', '') : '') }}"
            placeholder="Balance Amount">
        @error('opening_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" class="form-control @error('remarks') is-invalid @enderror" rows="2"
            placeholder="Remarks">{{ old('remarks', $isEdit ? $supplier->remarks : '') }}</textarea>
        @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 5 -->
    <div class="col-md-4 col-12">
        <label class="form-label">Bank Name</label>
        <input type="text" name="bank_name" class="form-control @error('bank_name') is-invalid @enderror"
            value="{{ old('bank_name', $isEdit ? $supplier->bank_name : '') }}" placeholder="Bank Name">
        @error('bank_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Account No</label>
        <input type="text" name="account_no" class="form-control @error('account_no') is-invalid @enderror"
            value="{{ old('account_no', $isEdit ? $supplier->account_no : '') }}" placeholder="Account No" maxlength="18" inputmode="numeric">
        @error('account_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">IFSC Code</label>
        <input type="text" name="ifsc_code" class="form-control text-uppercase @error('ifsc_code') is-invalid @enderror"
            value="{{ old('ifsc_code', $isEdit ? $supplier->ifsc_code : '') }}" placeholder="IFSC Code" maxlength="11">
        @error('ifsc_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 6 -->
    <div class="col-md-4 col-12">
        <label class="form-label">MICR Code</label>
        <input type="text" name="micr_code" class="form-control @error('micr_code') is-invalid @enderror"
            value="{{ old('micr_code', $isEdit ? $supplier->micr_code : '') }}" placeholder="MICR Code" maxlength="9" inputmode="numeric">
        @error('micr_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Branch Name</label>
        <input type="text" name="branch_name" class="form-control @error('branch_name') is-invalid @enderror"
            value="{{ old('branch_name', $isEdit ? $supplier->branch_name : '') }}" placeholder="Branch Name">
        @error('branch_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Branch City</label>
        <input type="text" name="branch_city" class="form-control @error('branch_city') is-invalid @enderror"
            value="{{ old('branch_city', $isEdit ? $supplier->branch_city : '') }}" placeholder="Branch City">
        @error('branch_city')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <!-- Row 7 -->
    <div class="col-md-4 col-12">
        <label class="form-label">Account Type</label>
        <select name="account_type" class="form-select @error('account_type') is-invalid @enderror">
            <option value="">Select Account Type</option>
            @foreach($accountTypes as $accType)
                <option value="{{ $accType }}" {{ old('account_type', $isEdit ? $supplier->account_type : '') === $accType ? 'selected' : '' }}>
                    {{ $accType }}
                </option>
            @endforeach
        </select>
        @error('account_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>

@include('components.gst-registrations-repeater', [
    'title' => 'Supplier GST Registrations',
    'fieldPrefix' => 'gst_registrations',
    'widgetId' => 'supplierGstWidget_' . $uid,
    'gstRegistered' => $isEdit ? ($supplier->gst_registered ?? false) : false,
    'registrations' => $isEdit ? ($supplier->gstRegistrations ?? collect()) : collect(),
])

<!-- Collapsed More Options -->
<div class="mt-4 pt-3 border-top">
    <button class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-2" type="button"
        data-bs-toggle="collapse" data-bs-target="#{{ $moreOptionsId }}" aria-expanded="false">
        <i class="bi bi-sliders"></i>
        <span>More options</span>
        <i class="bi bi-chevron-down small"></i>
    </button>

    <div class="collapse mt-3" id="{{ $moreOptionsId }}">
        <div class="p-3 bg-light rounded border">
            <div class="row g-3">
                <div class="col-md-4 col-12">
                    <label class="form-label">Supplier Code</label>
                    @if($isEdit)
                        <input type="text" class="form-control" value="{{ $supplier->code ?? $supplier->supplier_code }}" readonly disabled>
                    @else
                        <input type="text" name="code" class="form-control" value="{{ old('code') }}" placeholder="Auto-generated if blank">
                    @endif
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" value="{{ old('email', $isEdit ? $supplier->email : '') }}" placeholder="vendor@domain.com">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Payment Terms</label>
                    <input type="text" name="payment_terms" class="form-control" value="{{ old('payment_terms', $isEdit ? ($supplier->payment_terms ?? '30 Days') : '30 Days') }}" placeholder="e.g. 30 Days">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">City</label>
                    <input type="text" name="city" class="form-control" value="{{ old('city', $isEdit ? $supplier->city : '') }}" placeholder="City">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Pincode</label>
                    <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $isEdit ? $supplier->pincode : '') }}" placeholder="Pincode">
                </div>
                @if($isEdit && !empty($supplier->bank_details))
                    <div class="col-md-4 col-12">
                        <label class="form-label">Legacy Bank Details</label>
                        <input type="text" name="bank_details" class="form-control" value="{{ old('bank_details', $supplier->bank_details) }}">
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
