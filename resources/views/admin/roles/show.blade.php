@extends('layouts.app')
@section('title', 'Role Details — ' . ($role->role_name ?? $role->name))
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $role->role_name ?? $role->name }} <span class="text-muted fs-5">({{ $role->role_code ?? $role->code }})</span></h2>
                <p class="page-subtitle mb-0">Role metadata, assigned user count, and granted permission summary.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.roles.edit', $role) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-3"><span class="text-muted d-block">Role Name</span><strong>{{ $role->role_name ?? $role->name }}</strong></div>
                    <div class="col-md-3"><span class="text-muted d-block">Role Code</span><code>{{ $role->role_code ?? $role->code }}</code></div>
                    <div class="col-md-3"><span class="text-muted d-block">Category</span><span>{{ $role->role_category ?? 'Custom' }}</span></div>
                    <div class="col-md-3"><span class="text-muted d-block">Status</span><x-status-badge :status="$role->status" /></div>
                    <div class="col-md-3"><span class="text-muted d-block">Assigned Users</span><strong>{{ $role->users_count ?? 0 }}</strong></div>
                    <div class="col-md-3"><span class="text-muted d-block">Assigned Permissions</span><strong>{{ in_array(strtolower((string) ($role->role_code ?? $role->code)), ['super_admin', 'super admin'], true) ? 'All Permissions' : ($role->permissions_count ?? 0) }}</strong></div>
                    <div class="col-md-6"><span class="text-muted d-block">Description</span><div>{{ $role->description ?: '-' }}</div></div>
                </div>
            </div>
        </div>

        @if($role->permissions->isNotEmpty())
            <div class="card card-sattva">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Granted Permissions ({{ $role->permissions->count() }})</h6></div>
                <div class="card-sattva-body p-3">
                    <div class="d-flex flex-wrap gap-1">
                        @foreach($role->permissions as $perm)
                            <span class="badge bg-light text-dark border font-monospace">{{ $perm->code }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
