@php
    $isEdit = isset($employee) && $employee->exists;
@endphp

<div class="row g-3">
    <div class="col-md-4 col-12">
        <label class="form-label">Employee Code</label>
        @if($isEdit)
            <input type="text" class="form-control bg-light" value="{{ $employee->employee_code }}" readonly disabled>
        @else
            <input type="text" name="employee_code" class="form-control text-uppercase @error('employee_code') is-invalid @enderror"
                value="{{ old('employee_code', $nextCode ?? '') }}" placeholder="Auto-generated (e.g. EMP-0001)">
            @error('employee_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Employee Name</label>
        <input type="text" name="employee_name" class="form-control @error('employee_name') is-invalid @enderror"
            value="{{ old('employee_name', $isEdit ? $employee->employee_name : '') }}" required placeholder="Full Name">
        @error('employee_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Department</label>
        <select name="department_id" class="form-select @error('department_id') is-invalid @enderror">
            <option value="">Select Department</option>
            @foreach($departments as $d)
                <option value="{{ $d->id }}" {{ (string) old('department_id', $isEdit ? $employee->department_id : '') === (string) $d->id ? 'selected' : '' }}>
                    {{ $d->name }}
                </option>
            @endforeach
        </select>
        @error('department_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Plant</label>
        <select name="plant_id" class="form-select @error('plant_id') is-invalid @enderror">
            <option value="">All / Head Office</option>
            @foreach($plants as $p)
                <option value="{{ $p->id }}" {{ (string) old('plant_id', $isEdit ? $employee->plant_id : '') === (string) $p->id ? 'selected' : '' }}>
                    {{ $p->name }}
                </option>
            @endforeach
        </select>
        @error('plant_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Designation</label>
        <input type="text" name="designation" class="form-control @error('designation') is-invalid @enderror"
            value="{{ old('designation', $isEdit ? $employee->designation : '') }}" placeholder="e.g. Purchase Manager, QC Chemist">
        @error('designation')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Default System Role</label>
        <select name="default_role_id" class="form-select @error('default_role_id') is-invalid @enderror">
            <option value="">None (Select during User Creation)</option>
            @foreach($roles as $r)
                <option value="{{ $r->id }}" {{ (string) old('default_role_id', $isEdit ? $employee->default_role_id : '') === (string) $r->id ? 'selected' : '' }}>
                    {{ $r->role_name }}
                </option>
            @endforeach
        </select>
        @error('default_role_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Mobile Number</label>
        <input type="text" name="mobile" class="form-control @error('mobile') is-invalid @enderror"
            value="{{ old('mobile', $isEdit ? $employee->mobile : '') }}" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric" placeholder="10-digit mobile">
        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
            value="{{ old('email', $isEdit ? $employee->email : '') }}" placeholder="employee@sattvabotanical.local">
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label">Joining Date</label>
        <input type="date" name="joining_date" class="form-control @error('joining_date') is-invalid @enderror"
            value="{{ old('joining_date', $isEdit && $employee->joining_date ? $employee->joining_date->format('Y-m-d') : '') }}">
        @error('joining_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-4 col-12">
        <label class="form-label required">Employment Status</label>
        <select name="employment_status" data-keep-select="1" class="form-select @error('employment_status') is-invalid @enderror" required>
            @foreach(['Active', 'Inactive', 'Resigned'] as $st)
                <option value="{{ $st }}" {{ old('employment_status', $isEdit ? $employee->employment_status : 'Active') === $st ? 'selected' : '' }}>{{ $st }}</option>
            @endforeach
        </select>
        @error('employment_status')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>

    <div class="col-md-8 col-12">
        <label class="form-label">Remarks</label>
        <textarea name="remarks" rows="2" class="form-control @error('remarks') is-invalid @enderror" placeholder="Optional notes">{{ old('remarks', $isEdit ? $employee->remarks : '') }}</textarea>
        @error('remarks')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>
