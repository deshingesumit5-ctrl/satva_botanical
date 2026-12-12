@extends('layouts.app')
@section('title', 'Add Customer')
@section('content')
@php
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions(null, true);
    $selectedAddrStateId = old('state_id', '');
    $selectedAddrStateCode = old('state_code', optional($allStates->firstWhere('id', (int) $selectedAddrStateId))->gst_state_code ?? '');
    $isAddrSpecial = $selectedAddrStateId && ($allStates->firstWhere('id', (int) $selectedAddrStateId)?->state_type === 'SPECIAL_REFERENCE');
@endphp
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Add New Customer</h2>
            <p class="page-subtitle">Register pharmaceutical client, distributor or brand.</p>
        </div>
        <a href="{{ route('masters.customers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.customers.store') }}" method="POST">
                @csrf
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Customer Code</label>
                        <input type="text" name="customer_code" class="form-control bg-light fw-bold text-uppercase @error('code') is-invalid @enderror"
                            value="{{ old('customer_code', old('code', $nextCode ?? '')) }}" placeholder="Auto-generated if blank" readonly>
                        @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label required">Customer / Company Name</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                            value="{{ old('name') }}" required placeholder="e.g. PureHealth Nutra Corp">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="{{ old('contact_person') }}" placeholder="Contact Person">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Mobile Number</label>
                        <input type="text" name="mobile" value="{{ old('mobile') }}" class="form-control @error('mobile') is-invalid @enderror" required placeholder="9876543210" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric" title="Mobile number must be exactly 10 digits">
                        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="purchase@customer.com">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">PAN</label>
                        <input type="text" name="pan" value="{{ old('pan') }}" class="form-control text-uppercase @error('pan') is-invalid @enderror" placeholder="ABCDE1234F" maxlength="10" minlength="10" pattern="[A-Za-z0-9]{10}" title="PAN must be exactly 10 alphanumeric characters">
                        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Credit Limit (INR)</label>
                        <input type="number" step="0.01" name="credit_limit" class="form-control" value="{{ old('credit_limit', '0.00') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Opening Balance (₹)</label>
                        <input type="number" step="0.01" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror" value="{{ old('opening_balance', '0.00') }}" placeholder="0.00">
                        @error('opening_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label required">Status</label>
                        <select name="status" class="form-select" data-keep-select="1" required>
                            <option value="Active" {{ old('status', 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ old('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Billing Address</label>
                        <textarea name="billing_address" class="form-control" rows="2" placeholder="Full Billing Address...">{{ old('billing_address') }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Shipping Address</label>
                        <textarea name="shipping_address" class="form-control" rows="2" placeholder="Full Delivery / Factory Shipping Address...">{{ old('shipping_address') }}</textarea>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" value="{{ old('city') }}" placeholder="City">
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label mb-1">Address State</label>
                            <div class="form-check mb-1">
                                <input class="form-check-input state-special-toggle" type="checkbox" id="custCreateAddrSpecial"
                                    data-target-select="#custCreateAddrState" {{ $isAddrSpecial ? 'checked' : '' }}>
                                <label class="form-check-label small text-muted" for="custCreateAddrSpecial">Special ref</label>
                            </div>
                        </div>
                        <select name="state_id" id="custCreateAddrState" class="form-select @error('state_id') is-invalid @enderror">
                            <option value="">Select Address State</option>
                            @foreach($allStates as $st)
                                <option value="{{ $st->id }}" data-code="{{ $st->gst_state_code }}" data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                                    {{ (string) $selectedAddrStateId === (string) $st->id ? 'selected' : '' }}>
                                    {{ $st->display_label }}@if($st->status !== 'Active') (Inactive)@endif
                                </option>
                            @endforeach
                        </select>
                        @error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">State Code</label>
                        <input type="text" name="state_code" id="custCreateAddrStateCode"
                            class="form-control bg-light text-center @error('state_code') is-invalid @enderror"
                            value="{{ $selectedAddrStateCode }}" readonly placeholder="Auto">
                        @error('state_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Payment Terms (Days)</label>
                        <input type="number" name="payment_terms_days" class="form-control" value="{{ old('payment_terms_days', 30) }}">
                    </div>
                </div>

                @include('components.gst-registrations-repeater', [
                    'title' => 'Customer GST Registrations',
                    'fieldPrefix' => 'gst_registrations',
                    'widgetId' => 'custCreateGstWidget',
                    'gstRegistered' => false,
                    'registrations' => collect(),
                ])

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.customers.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Save Customer</button>
                </div>
            </form>
        </div>
    </div>
</div>
@include('masters.customers._state_code_script', [
    'uid' => 'create',
    'selectId' => 'custCreateAddrState',
    'codeInputId' => 'custCreateAddrStateCode',
    'specialId' => 'custCreateAddrSpecial',
])
@endsection
