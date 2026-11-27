@extends('layouts.app')
@section('title', 'Add New User')
@section('content')
<div class="container-fluid px-0" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Create User Account</h2>
            <p class="page-subtitle">Select an active employee from Employee Master to auto-fetch profile and default role.</p>
        </div>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('admin.users.store') }}" method="POST" autocomplete="off" id="createUserForm" data-anti-autofill="create-user">
                @csrf

                <!-- Two invisible decoy inputs placed off-screen (not display:none) before credentials -->
                <div aria-hidden="true" style="position: absolute; left: -9999px; top: -9999px; width: 1px; height: 1px; overflow: hidden; opacity: 0; pointer-events: none;">
                    <input type="text" name="decoy_username_prevent_autofill" tabindex="-1" autocomplete="username">
                    <input type="password" name="decoy_password_prevent_autofill" tabindex="-1" autocomplete="current-password">
                </div>

                @php
                    $preselectedEmpId = old('employee_id', request('employee_id'));
                @endphp
                <div class="p-3 bg-light rounded border mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label fw-bold mb-0">Select Employee (from Employee Master)</label>
                        @if(auth()->user()?->hasPermission('masters.employees.add'))
                            <a href="{{ route('masters.employees.create') }}" class="small text-success text-decoration-none">+ New Employee</a>
                        @endif
                    </div>
                    <select name="employee_id" id="userEmployeeSelect" class="form-select @error('employee_id') is-invalid @enderror">
                        <option value="">-- Select Eligible Active Employee --</option>
                        @foreach($eligibleEmployees ?? [] as $emp)
                            <option value="{{ $emp->id }}"
                                data-code="{{ $emp->employee_code }}"
                                data-name="{{ $emp->employee_name }}"
                                data-email="{{ $emp->email }}"
                                data-mobile="{{ $emp->mobile }}"
                                data-dept="{{ $emp->department_id }}"
                                data-plant="{{ $emp->plant_id }}"
                                data-designation="{{ $emp->designation }}"
                                data-default-role="{{ $emp->default_role_id }}"
                                data-default-role-name="{{ $emp->defaultRole?->role_name ?? '' }}"
                                {{ (string) $preselectedEmpId === (string) $emp->id ? 'selected' : '' }}>
                                {{ $emp->employee_code }} — {{ $emp->employee_name }}@if($emp->department) ({{ $emp->department->name }})@endif
                            </option>
                        @endforeach
                    </select>
                    @error('employee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="small text-muted mt-1" id="empMetaSummary">
                        Selecting an employee auto-populates Employee Code, Name, Department, Plant, Contact, and Default Role.
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label required">Employee / Full Name</label>
                        <input type="text" name="name" id="userEmpName" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" required placeholder="e.g. Ramesh Kumar" autocomplete="off">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Employee Code / ID</label>
                        <input type="text" name="employee_code" id="userEmpCode" value="{{ old('employee_code') }}" class="form-control @error('employee_code') is-invalid @enderror" placeholder="Auto-fetched or USR-0002" autocomplete="off">
                        @error('employee_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Designation</label>
                        <input type="text" id="userEmpDesignation" class="form-control bg-light" value="" readonly placeholder="-">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label required">Email Address</label>
                        <input type="email" name="email" id="userEmpEmail" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required placeholder="user@sattvabotanical.local" autocomplete="off">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Mobile Number</label>
                        <input type="text" name="mobile" id="userEmpMobile" value="{{ old('mobile') }}" class="form-control @error('mobile') is-invalid @enderror" placeholder="9876543210" maxlength="10" minlength="10" pattern="[0-9]{10}" inputmode="numeric" title="Mobile number must be exactly 10 digits" autocomplete="off">
                        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label required">Username</label>
                        <input type="text" name="username" id="create_user_username" value=""
                            class="form-control anti-autofill-username @error('username') is-invalid @enderror"
                            required placeholder="e.g. ramesh.k"
                            autocomplete="off" readonly onfocus="this.removeAttribute('readonly');">
                        @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Password</label>
                        <div class="position-relative">
                            <input type="password" name="password" id="create_user_password" value=""
                                class="form-control pe-5 anti-autofill-password @error('password') is-invalid @enderror"
                                required minlength="8" placeholder="Min 8 characters"
                                autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                            <button type="button" class="btn btn-sm border-0 bg-transparent position-absolute top-50 end-0 translate-middle-y me-2 text-muted password-eye-toggle"
                                data-target="create_user_password" tabindex="-1" title="Show/Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">Confirm Password</label>
                        <div class="position-relative">
                            <input type="password" name="password_confirmation" id="create_user_password_confirmation" value=""
                                class="form-control pe-5 anti-autofill-password"
                                required minlength="8" placeholder="Confirm password"
                                autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');">
                            <button type="button" class="btn btn-sm border-0 bg-transparent position-absolute top-50 end-0 translate-middle-y me-2 text-muted password-eye-toggle"
                                data-target="create_user_password_confirmation" tabindex="-1" title="Show/Hide Password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label required">Assigned Role <span id="defaultRoleBadge" class="badge bg-info-subtle text-info-emphasis d-none">Default</span></label>
                        <select name="role_id" id="userRoleSelect" class="form-select @error('role_id') is-invalid @enderror" required>
                            <option value="">Select Role</option>
                            @foreach($roles as $r)
                                <option value="{{ $r->id }}" {{ old('role_id') == $r->id ? 'selected' : '' }}>{{ $r->name }}</option>
                            @endforeach
                        </select>
                        @error('role_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Assigned Plant</label>
                        <select name="plant_id" id="userPlantSelect" class="form-select">
                            <option value="">All Plants (Super Access)</option>
                            @foreach($plants as $p)
                                <option value="{{ $p->id }}" {{ old('plant_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Department</label>
                        <select name="department_id" id="userDeptSelect" class="form-select">
                            <option value="">Select Department</option>
                            @foreach($departments as $d)
                                <option value="{{ $d->id }}" {{ old('department_id') == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">User Status</label>
                    <select name="status" class="form-select" style="max-width: 220px;">
                        <option value="Active" {{ old('status', 'Active') === 'Active' ? 'selected' : '' }}>Active</option>
                        <option value="Pending Setup" {{ old('status') === 'Pending Setup' ? 'selected' : '' }}>Pending Setup</option>
                        <option value="Inactive" {{ old('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        <option value="Locked" {{ old('status') === 'Locked' ? 'selected' : '' }}>Locked</option>
                    </select>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('admin.users.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-primary-sattva">Create User</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    function clearCreateUserCredentials(root) {
        const scope = root || document;
        scope.querySelectorAll('.anti-autofill-username, .anti-autofill-password').forEach(function (el) {
            el.value = '';
            el.setAttribute('readonly', 'readonly');
        });
    }

    function applySelectedEmployee(empSel) {
        if (!empSel) return;
        const opt = empSel.options[empSel.selectedIndex];
        if (!opt || !opt.value) {
            document.getElementById('defaultRoleBadge')?.classList.add('d-none');
            return;
        }
        const nameEl = document.getElementById('userEmpName');
        const codeEl = document.getElementById('userEmpCode');
        const desigEl = document.getElementById('userEmpDesignation');
        const emailEl = document.getElementById('userEmpEmail');
        const mobileEl = document.getElementById('userEmpMobile');
        const deptEl = document.getElementById('userDeptSelect');
        const plantEl = document.getElementById('userPlantSelect');
        const roleEl = document.getElementById('userRoleSelect');
        const badge = document.getElementById('defaultRoleBadge');
        const summary = document.getElementById('empMetaSummary');

        if (nameEl) nameEl.value = opt.dataset.name || '';
        if (codeEl) codeEl.value = opt.dataset.code || '';
        if (desigEl) desigEl.value = opt.dataset.designation || '';
        if (emailEl && opt.dataset.email) emailEl.value = opt.dataset.email;
        if (mobileEl && opt.dataset.mobile) mobileEl.value = opt.dataset.mobile;
        if (deptEl && opt.dataset.dept) deptEl.value = opt.dataset.dept;
        if (plantEl) plantEl.value = opt.dataset.plant || '';

        if (roleEl && opt.dataset.defaultRole) {
            roleEl.value = opt.dataset.defaultRole;
            if (badge) {
                badge.textContent = 'Default: ' + (opt.dataset.defaultRoleName || 'From Employee');
                badge.classList.remove('d-none');
            }
        } else if (badge) {
            badge.classList.add('d-none');
        }

        if (summary) {
            summary.textContent = 'Linked to ' + (opt.dataset.code || '') + ' (' + (opt.dataset.designation || 'No designation') + '). You may confirm or override the assigned role below.';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        clearCreateUserCredentials(document);
        setTimeout(function () { clearCreateUserCredentials(document); }, 50);

        const empSel = document.getElementById('userEmployeeSelect');
        if (empSel) {
            empSel.addEventListener('change', function () { applySelectedEmployee(empSel); });
            if (empSel.value) applySelectedEmployee(empSel);
        }
    });

    window.addEventListener('pageshow', function () {
        clearCreateUserCredentials(document);
    });

    document.addEventListener('show.bs.modal', function (e) {
        clearCreateUserCredentials(e.target);
    });
})();
</script>
@endpush
