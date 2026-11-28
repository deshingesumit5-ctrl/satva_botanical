@extends('layouts.app')
@section('title', 'Company Settings')
@section('content')
@php
    $allStates = $states ?? \App\Models\StateMaster::dropdownOptions($company->state_id ?? null, true);
    $selectedAddrStateId = old('state_id', $company->state_id ?? '');
    $isAddrSpecial = $selectedAddrStateId && ($allStates->firstWhere('id', (int) $selectedAddrStateId)?->state_type === 'SPECIAL_REFERENCE');
@endphp
<div class="container-fluid px-0" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Company Profile & Branding</h2>
            <p class="page-subtitle">Configure legal entity, office address state, botanical licenses, and multi-state GST registrations.</p>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('settings.company.update') }}" method="POST" enctype="multipart/form-data">
                @csrf @method('PUT')
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Company Code</label>
                        <input type="text" name="company_code" class="form-control text-uppercase" value="{{ old('company_code', $company->company_code ?? 'COMP-001') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label required">Company Legal Name</label>
                        <input type="text" name="company_name" class="form-control @error('company_name') is-invalid @enderror"
                            value="{{ old('company_name', $company->company_name ?? 'Sattva Botanical Pvt Ltd') }}" required>
                        @error('company_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Primary GSTIN (Synced from Default)</label>
                        <input type="text" class="form-control bg-light" value="{{ $company->gstin ?? 'Not Registered' }}" readonly>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Short Name</label>
                        <input type="text" name="short_name" class="form-control" value="{{ old('short_name', $company->short_name ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">PAN</label>
                        <input type="text" name="pan" class="form-control text-uppercase @error('pan') is-invalid @enderror"
                            value="{{ old('pan', $company->pan ?? '') }}" placeholder="ABCDE1234F" maxlength="10" minlength="10" pattern="[A-Za-z0-9]{10}" title="PAN must be exactly 10 alphanumeric characters">
                        @error('pan')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">CIN No</label>
                        <input type="text" name="cin_no" class="form-control text-uppercase" value="{{ old('cin_no', $company->cin_no ?? '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Ayush / Drug License No</label>
                        <input type="text" name="drug_license_no" class="form-control" value="{{ old('drug_license_no', $company->drug_license_no ?? '') }}">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="{{ old('contact_person', $company->contact_person ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Contact Email</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $company->email ?? '') }}">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone / Mobile</label>
                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror @error('contact_number') is-invalid @enderror"
                            value="{{ old('phone', $company->phone ?? $company->contact_number ?? '') }}" placeholder="9876543210" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @error('contact_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
                    <div class="col-md-4">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" value="{{ old('city', $company->city ?? '') }}">
                    </div>
                    <div class="col-md-4">
                        <div class="d-flex justify-content-between align-items-center">
                            <label class="form-label mb-1">Registered Office State</label>
                            <div class="form-check mb-1">
                                <input class="form-check-input state-special-toggle" type="checkbox" id="coAddrSpecial"
                                    data-target-select="#companyAddrStateSelect" {{ $isAddrSpecial ? 'checked' : '' }}>
                                <label class="form-check-label small text-muted" for="coAddrSpecial">Special ref</label>
                            </div>
                        </div>
                        <select name="state_id" id="companyAddrStateSelect" class="form-select @error('state_id') is-invalid @enderror">
                            <option value="">Select Address State</option>
                            @foreach($allStates as $st)
                                <option value="{{ $st->id }}" data-special="{{ $st->state_type === 'SPECIAL_REFERENCE' ? '1' : '0' }}"
                                    {{ (string) $selectedAddrStateId === (string) $st->id ? 'selected' : '' }}>
                                    {{ $st->display_label }}@if($st->status !== 'Active') (Inactive)@endif
                                </option>
                            @endforeach
                        </select>
                        @error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Pincode</label>
                        <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $company->pincode ?? '') }}">
                    </div>
                </div>

                @include('components.gst-registrations-repeater', [
                    'title' => 'Company GST Registrations',
                    'fieldPrefix' => 'gst_registrations',
                    'widgetId' => 'companyGstWidget',
                    'gstRegistered' => $company->gst_registered ?? false,
                    'registrations' => $company->gstRegistrations ?? collect(),
                ])

                <div class="mb-4">
                    <label class="form-label">Company Logo (For BMR & Invoices)</label>
                    <input type="file" name="logo" class="form-control">
                    @if(!empty($company->logo))
                        <div class="mt-2"><img src="{{ \App\Support\MediaStorage::url($company->logo) }}" height="50" class="rounded border p-1"></div>
                    @endif
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-primary-sattva" onclick="confirmEdit('Do you want to update Company Settings?', this.closest('form'))">Save Company Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
