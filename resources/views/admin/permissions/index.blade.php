@extends('layouts.app')
@section('title', 'Permission Matrix')
@section('content')
@php
    $isSuperAdminRole = $selectedRole && in_array(strtolower((string) $selectedRole->role_code), ['super_admin', 'super admin'], true);
    $canEditMatrix = auth()->user() && (auth()->user()->hasPermission('admin.permissions.edit') || auth()->user()->hasPermission('admin.permissions.add'));
@endphp
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
        <div>
            <div class="d-flex align-items-center gap-1 fw-bold text-uppercase mb-1" style="color: #059669; font-size: 12px; letter-spacing: 0.06em;">
                <i class="bi bi-shield-check"></i> ACCESS MANAGEMENT
            </div>
            <h2 class="page-title">Role Permission Matrix</h2>
            <p class="page-subtitle">Centralized dynamic menu, submenu and action-level access control.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form action="{{ route('admin.permissions.index') }}" method="GET" class="d-flex flex-wrap align-items-center gap-2">
                <label class="text-nowrap fw-semibold small mb-0">Select Role:</label>
                <select name="role_id" class="form-select" style="min-width: 210px;" onchange="this.form.submit()">
                    @foreach($roles as $r)
                        <option value="{{ $r->id }}" {{ $selectedRole && $selectedRole->id == $r->id ? 'selected' : '' }}>
                            {{ $r->role_name ?? $r->name }} ({{ $r->status }})
                        </option>
                    @endforeach
                </select>

                @if($selectedRole && !$isSuperAdminRole && $canEditMatrix)
                    <label class="text-nowrap fw-semibold small mb-0 ms-2">Copy From:</label>
                    <select name="copy_from_role_id" class="form-select" style="min-width: 190px;" onchange="this.form.submit()">
                        <option value="">-- Current Role --</option>
                        @foreach($roles as $r)
                            @if($r->id !== $selectedRole->id)
                                <option value="{{ $r->id }}" {{ ($copyFromRoleId ?? '') == $r->id ? 'selected' : '' }}>
                                    {{ $r->role_name ?? $r->name }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                @endif
            </form>
        </div>
    </div>

    @if(!empty($makerCheckerEnabled) && ($pendingRequests ?? collect())->isNotEmpty())
        <div class="card card-sattva border-warning mb-4">
            <div class="card-header bg-warning-subtle py-2 px-4 d-flex justify-content-between align-items-center">
                <span class="fw-bold text-warning-emphasis"><i class="bi bi-hourglass-split me-1"></i> Pending Permission Change Requests (Maker-Checker)</span>
                <span class="badge bg-warning text-dark">{{ $pendingRequests->count() }} Pending</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Role</th>
                            <th>Requested By</th>
                            <th>Permissions</th>
                            <th>Remarks</th>
                            <th>Requested At</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingRequests as $req)
                            <tr>
                                <td class="fw-semibold">{{ $req->role?->role_name }}</td>
                                <td>{{ $req->requester?->name ?? '-' }}</td>
                                <td><span class="badge bg-light text-dark border">{{ count($req->requested_permissions ?? []) }} actions</span></td>
                                <td class="small">{{ $req->remarks ?: '-' }}</td>
                                <td class="small text-muted">{{ $req->requested_at?->format('d-m-Y H:i') }}</td>
                                <td class="text-end text-nowrap">
                                    @if(auth()->user()?->hasPermission('admin.permissions.approve'))
                                        <form action="{{ route('admin.permissions.approve-change', $req) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <form action="{{ route('admin.permissions.reject-change', $req) }}" method="POST" class="d-inline ms-1">
                                            @csrf
                                            <input type="hidden" name="remarks" value="Rejected by checker">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($selectedRole)
        <form action="{{ route('admin.permissions.save') }}" method="POST" id="permissionMatrixForm">
            @csrf
            <input type="hidden" name="role_id" value="{{ $selectedRole->id }}">

            <div class="card card-sattva mb-4">
                <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                    <div>
                        <span class="fw-bold">Permissions for Role: <span class="text-success">{{ $selectedRole->role_name ?? $selectedRole->name }}</span></span>
                        <code class="ms-2 small">{{ $selectedRole->role_code }}</code>
                        <span class="badge-status badge-status-{{ strtolower($selectedRole->status) }} ms-1">{{ $selectedRole->status }}</span>
                        @if($selectedRole->description)
                            <div class="text-muted small mt-1">{{ $selectedRole->description }}</div>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-light text-dark border" id="selectedPermCountBadge">{{ count($assignedPermissionCodes) }} Enabled</span>
                        @if(!$isSuperAdminRole && $canEditMatrix)
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllCheckboxes(true)">Select All</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllCheckboxes(false)">Clear All</button>
                            <button type="submit" class="btn btn-sm btn-primary-sattva">
                                <i class="bi bi-check-lg me-1"></i> Save Matrix
                            </button>
                        @elseif($isSuperAdminRole)
                            <span class="badge bg-success-subtle text-success border border-success-subtle">Super Admin inherently possesses all permissions</span>
                        @endif
                    </div>
                </div>

                @include('admin.permissions._matrix_table', [
                    'sections' => $sections,
                    'actions' => $actions,
                    'assignedPermissionCodes' => $assignedPermissionCodes,
                    'isReadonly' => $isSuperAdminRole || !$canEditMatrix,
                ])

                @if(!$isSuperAdminRole && $canEditMatrix)
                    <div class="card-footer bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="flex-grow-1" style="max-width: 480px;">
                            <input type="text" name="change_reason" class="form-control form-control-sm" placeholder="Optional change reason / audit note...">
                        </div>
                        <button type="submit" class="btn btn-primary-sattva px-4">
                            <i class="bi bi-check-lg me-1"></i> Save Matrix
                        </button>
                    </div>
                @endif
            </div>
        </form>
    @else
        <div class="alert alert-info">Please select a role to configure permissions.</div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('modulePermissionsTable');
    const badge = document.getElementById('selectedPermCountBadge');
    if (!table || !badge) return;
    function updateCount() {
        const count = table.querySelectorAll('.perm-cb:checked').length;
        badge.textContent = count + ' Enabled';
    }
    table.addEventListener('change', function () { setTimeout(updateCount, 10); });
    updateCount();
});
</script>
@endpush
