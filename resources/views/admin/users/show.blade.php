@extends('layouts.app')
@section('title', 'User Details — ' . ($user->username ?? $user->name))
@section('content')
    @php
        $displayStatus = $user->user_status ?: $user->status;
    @endphp
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $user->name }} <span class="text-muted fs-5">({{ $user->username }})</span></h2>
                <p class="page-subtitle mb-0">User account profile, role assignment, and facility linkage.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">User ID</span><strong>{{ $user->user_id ?: '-' }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Full Name</span><strong>{{ $user->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$displayStatus" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Username</span><code>{{ $user->username }}</code></div>
                    <div class="col-md-4"><span class="text-muted d-block">Email</span><span>{{ $user->email }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Assigned Role</span><span>{{ $user->role?->role_name ?? ($user->role?->name ?? '-') }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Employee</span><span>{{ $user->employee ? ($user->employee->employee_code . ' - ' . $user->employee->employee_name) : '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Department</span><span>{{ $user->employee?->department?->name ?? $user->department?->name ?? '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Plant</span><span>{{ $user->plant?->name ?? '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Last Login</span><span>{{ $user->last_login_at?->format('d-m-Y H:i') ?? 'Never' }}</span></div>
                </div>
            </div>
        </div>
    </div>
@endsection
