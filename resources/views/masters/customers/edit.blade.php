@extends('layouts.app')
@section('title', 'Edit Customer')
@section('content')
@php
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($customer->state_id, true);
    $selectedAddrStateId = old('state_id', $customer->state_id ?? '');
    $selectedAddrStateCode = old('state_code', optional($allStates->firstWhere('id', (int) $selectedAddrStateId))->gst_state_code ?? ($customer->state_code ?? ''));
    $isAddrSpecial = $selectedAddrStateId && ($allStates->firstWhere('id', (int) $selectedAddrStateId)?->state_type === 'SPECIAL_REFERENCE');
@endphp
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Customer: {{ $customer->name }}</h2>
            <p class="page-subtitle">Update customer contacts, address state, and multi-state GST registrations.</p>
        </div>
        <a href="{{ route('masters.customers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.customers.update', $customer) }}" method="POST">
                @csrf @method('PUT')
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Customer Code</label>
                        <input type="text" class="form-control" value="{{ $customer->code ?? $customer->customer_code }}" disabled>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label required">Customer / Company Name</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $customer->name) }}" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="{{ old('contact_person', $customer->contact_person) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Mobile Number</label>
                        <input type="text" name="mobile" class="form-control @error('mobile') is-invalid @enderror"
                            value="{{ old('mobile', $customer->mobile) }}" required placeholder="9876543210" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric">
                        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" value="{{ old('email', $customer->email) }}">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Primary GSTIN (Default)</label>
                        <input type="text" class="form-control bg-light" value="{{ $customer->gstin ?: 'Not Registered' }}" readonly>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">PAN</label>
                        <input type="text" name="pan" class="form-control text-uppercase @error('pan') is-invalid @enderror"
                            value="{{ old('pan', $customer->pan) }}" placeholder="ABCDE1234F" maxlength="10" minlength="10" pattern="[A-Za-z0-9]{10}">
                        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Credit Limit (INR)</label>
                        <input type="number" step="0.01" name="credit_limit" class="form-control" value="{{ old('credit_limit', $customer->credit_limit) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Opening Balance (₹)</label>
                        <input type="number" step="0.01" name="opening_balance" class="form-control @error('opening_balance') is-invalid @enderror"
                            value="{{ old('opening_balance', number_format((float) ($customer->opening_balance ?? 0), 2, '.', '')) }}" placeholder="0.00">
                        @error('opening_balance')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label">Billing Address</label>
                        <textarea name="billing_address" class="form-control" rows="2">{{ old('billing_address', $customer->billing_address) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Shipping Address</label>
                        <textarea name="shipping_address" class="form-control" rows="2">{{ old('shipping_address', $customer->shipping_address) }}</textarea>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-2">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" value="{{ old('city', $customer->city) }}">
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label mb-1">Address State</label>
                            <div class="form-check mb-1">
                                <input class="form-check-input state-special-toggle" type="checkbox" id="custEditAddrSpecial"
                                    data-target-select="#custEditAddrState" {{ $isAddrSpecial ? 'checked' : '' }}>
                                <label class="form-check-label small text-muted" for="custEditAddrSpecial">Special ref</label>
                            </div>
                        </div>
                        <select name="state_id" id="custEditAddrState" class="form-select @error('state_id') is-invalid @enderror">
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
                        <input type="text" name="state_code" id="custEditAddrStateCode"
                            class="form-control bg-light text-center @error('state_code') is-invalid @enderror"
                            value="{{ $selectedAddrStateCode }}" readonly placeholder="Auto">
                        @error('state_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Payment Terms (Days)</label>
                        <input type="number" name="payment_terms_days" class="form-control" value="{{ old('payment_terms_days', $customer->payment_terms_days) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label required">Status</label>
                        <select name="status" class="form-select" data-keep-select="1" required>
                            <option value="Active" {{ old('status', $customer->status) === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ old('status', $customer->status) === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                </div>

                @include('components.gst-registrations-repeater', [
                    'title' => 'Customer GST Registrations',
                    'fieldPrefix' => 'gst_registrations',
                    'widgetId' => 'custEditGstWidget_' . $customer->id,
                    'gstRegistered' => $customer->gst_registered ?? false,
                    'registrations' => $customer->gstRegistrations ?? collect(),
                ])

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.customers.index') }}" class="btn btn-light">Cancel</a>
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Do you want to update this Customer?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>
@include('masters.customers._state_code_script', [
    'uid' => 'edit_' . $customer->id,
    'selectId' => 'custEditAddrState',
    'codeInputId' => 'custEditAddrStateCode',
    'specialId' => 'custEditAddrSpecial',
])
@endsection
