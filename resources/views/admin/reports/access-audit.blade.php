@extends('layouts.app')
@section('title', 'Access Audit Report')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="page-title">Access Audit Report</h2>
            <p class="page-subtitle">Track role permission changes, user role assignments, and login/logout audit events.</p>
        </div>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'tab' => $tab]) }}" class="btn btn-outline-secondary" data-action="export">
            <i class="bi bi-download me-1"></i> Export Current Tab CSV
        </a>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('admin.reports.access-audit') }}" method="GET" class="row g-2 align-items-center">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="col-md-3">
                    <select name="user_id" class="form-select">
                        <option value="">All Users</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" {{ request('user_id') == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="role_id" class="form-select">
                        <option value="">All Roles</option>
                        @foreach($roles as $r)
                            <option value="{{ $r->id }}" {{ request('role_id') == $r->id ? 'selected' : '' }}>{{ $r->role_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><input type="date" name="from_date" value="{{ request('from_date') }}" class="form-control"></div>
                <div class="col-md-2"><input type="date" name="to_date" value="{{ request('to_date') }}" class="form-control"></div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                    <a href="{{ route('admin.reports.access-audit', ['tab' => $tab]) }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'permissions' ? 'active fw-bold' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => 'permissions']) }}">Role Permission Changes</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'roles' ? 'active fw-bold' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => 'roles']) }}">User Role Assignments</a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'logins' ? 'active fw-bold' : '' }}" href="{{ request()->fullUrlWithQuery(['tab' => 'logins']) }}">User Login History</a>
        </li>
    </ul>

    <div class="card card-sattva">
        <div class="table-responsive">
            @if($tab === 'roles')
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Timestamp</th><th>Target User</th><th>Action</th><th>Previous Role</th><th>New Role</th><th>Changed By</th><th>Remarks</th></tr>
                    </thead>
                    <tbody>
                        @forelse($roleAudits as $row)
                            <tr>
                                <td>{{ $row->changed_at?->format('d-m-Y H:i:s') }}</td>
                                <td class="fw-semibold">{{ $row->user?->name ?? '-' }}</td>
                                <td><span class="badge bg-info-subtle text-info-emphasis">{{ $row->action_type }}</span></td>
                                <td>{{ $row->oldRole?->role_name ?? '-' }}</td>
                                <td class="fw-semibold text-success">{{ $row->newRole?->role_name ?? '-' }}</td>
                                <td>{{ $row->changedByUser?->name ?? 'System' }}</td>
                                <td>{{ $row->remarks ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4 text-muted">No role assignment audit records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if($roleAudits->hasPages())<div class="card-footer bg-white py-2">{{ $roleAudits->links() }}</div>@endif
            @elseif($tab === 'logins')
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Login Time</th><th>Logout Time</th><th>Identifier</th><th>User</th><th>Status</th><th>IP Address</th><th>Reason</th></tr>
                    </thead>
                    <tbody>
                        @forelse($loginAudits as $row)
                            <tr>
                                <td>{{ $row->login_time?->format('d-m-Y H:i:s') }}</td>
                                <td>{{ $row->logout_time?->format('d-m-Y H:i:s') ?? '-' }}</td>
                                <td><code>{{ $row->login_identifier }}</code></td>
                                <td>{{ $row->user?->name ?? '-' }}</td>
                                <td><span class="badge {{ $row->login_status === 'Success' ? 'bg-success' : 'bg-danger' }}">{{ $row->login_status }}</span></td>
                                <td>{{ $row->ip_address }}</td>
                                <td>{{ $row->failure_reason ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center py-4 text-muted">No login audit records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if($loginAudits->hasPages())<div class="card-footer bg-white py-2">{{ $loginAudits->links() }}</div>@endif
            @else
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Timestamp</th><th>Role</th><th>Menu</th><th>Action</th><th>Old</th><th>New</th><th>Changed By</th><th>Reason</th></tr>
                    </thead>
                    <tbody>
                        @forelse($permissionAudits as $row)
                            <tr>
                                <td>{{ $row->changed_at?->format('d-m-Y H:i:s') }}</td>
                                <td class="fw-semibold">{{ $row->role?->role_name ?? '-' }}</td>
                                <td><code>{{ $row->menu_code }}</code></td>
                                <td><span class="badge bg-light text-dark border">{{ $row->action_code }}</span></td>
                                <td>{!! $row->old_permission ? '<span class="text-success">Allowed</span>' : '<span class="text-muted">Denied</span>' !!}</td>
                                <td>{!! $row->new_permission ? '<span class="text-success fw-bold">Allowed</span>' : '<span class="text-danger">Denied</span>' !!}</td>
                                <td>{{ $row->changedByUser?->name ?? 'System' }}</td>
                                <td>{{ $row->change_reason ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center py-4 text-muted">No permission change audit records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if($permissionAudits->hasPages())<div class="card-footer bg-white py-2">{{ $permissionAudits->links() }}</div>@endif
            @endif
        </div>
    </div>
</div>
@endsection
