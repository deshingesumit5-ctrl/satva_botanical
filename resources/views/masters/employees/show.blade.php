@extends('layouts.app')
@section('title', 'Employee: ' . $employee->employee_name)
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <h2 class="page-title mb-0">{{ $employee->employee_name }}</h2>
                <span class="badge-status {{ $employee->employment_status === 'Active' ? 'badge-status-active' : 'badge-status-inactive' }}">{{ $employee->employment_status }}</span>
            </div>
            <p class="page-subtitle">Employee Code: {{ $employee->employee_code }}</p>
        </div>
        <div class="d-flex gap-2">
            @if(!$employee->user && $employee->employment_status === 'Active' && auth()->user()?->hasPermission('admin.users.add'))
                <a href="{{ route('admin.users.create', ['employee_id' => $employee->id]) }}" class="btn btn-outline-success">
                    <i class="bi bi-person-plus me-1"></i> Create Login User
                </a>
            @endif
            <a href="{{ route('masters.employees.edit', $employee) }}" class="btn btn-primary-sattva"><i class="bi bi-pencil me-1"></i> Edit</a>
            <a href="{{ route('masters.employees.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-md-7">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Employee Information</h6></div>
                <div class="card-sattva-body p-4">
                    <div class="row g-3">
                        <div class="col-6"><label class="text-muted small">Employee Code</label><div class="fw-semibold">{{ $employee->employee_code }}</div></div>
                        <div class="col-6"><label class="text-muted small">Employee Name</label><div class="fw-semibold">{{ $employee->employee_name }}</div></div>
                        <div class="col-6"><label class="text-muted small">Department</label><div class="fw-semibold">{{ $employee->department?->name ?? '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Plant</label><div class="fw-semibold">{{ $employee->plant?->name ?? 'All Plants' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Designation</label><div class="fw-semibold">{{ $employee->designation ?: '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Default System Role</label><div class="fw-semibold">{{ $employee->defaultRole?->role_name ?? 'Not Configured' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Mobile</label><div class="fw-semibold">{{ $employee->mobile ?: '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Email</label><div class="fw-semibold">{{ $employee->email ?: '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Joining Date</label><div class="fw-semibold">{{ $employee->joining_date?->format('d-m-Y') ?? '-' }}</div></div>
                        <div class="col-6"><label class="text-muted small">Status</label><div class="fw-semibold">{{ $employee->employment_status }}</div></div>
                        <div class="col-12"><label class="text-muted small">Remarks</label><div class="fw-semibold">{{ $employee->remarks ?: '-' }}</div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Linked ERP Login Account</h6></div>
                <div class="card-sattva-body p-4">
                    @if($employee->user)
                        <div class="mb-2"><label class="text-muted small">User ID</label><div class="fw-semibold">{{ $employee->user->user_id }}</div></div>
                        <div class="mb-2"><label class="text-muted small">Username</label><div><code>{{ $employee->user->username }}</code></div></div>
                        <div class="mb-2"><label class="text-muted small">Assigned Role</label><div class="fw-semibold">{{ $employee->user->role?->role_name ?? '-' }}</div></div>
                        <div class="mb-3"><label class="text-muted small">Account Status</label><div class="fw-semibold">{{ $employee->user->user_status ?: $employee->user->status }}</div></div>
                        @if(auth()->user()?->hasPermission('admin.users.edit'))
                            <a href="{{ route('admin.users.edit', $employee->user) }}" class="btn btn-sm btn-outline-primary">Manage Login Account</a>
                        @endif
                    @else
                        <p class="text-muted mb-0">No login account created for this employee yet.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
