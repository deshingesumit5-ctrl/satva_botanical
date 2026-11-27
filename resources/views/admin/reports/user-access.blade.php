@extends('layouts.app')
@section('title', 'User Access Report')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="page-title">User Effective Access Report</h2>
            <p class="page-subtitle">View user-wise linked employee, assigned roles, effective status, and accessible modules.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-outline-secondary" data-action="export">
                <i class="bi bi-download me-1"></i> Export CSV
            </a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
        </div>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('admin.reports.user-access') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search name, username, employee code..."></div>
                <div class="col-md-3">
                    <select name="role_id" class="form-select">
                        <option value="">All Roles</option>
                        @foreach($roles as $r)
                            <option value="{{ $r->id }}" {{ request('role_id') == $r->id ? 'selected' : '' }}>{{ $r->role_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="department_id" class="form-select">
                        <option value="">All Departments</option>
                        @foreach($departments as $d)
                            <option value="{{ $d->id }}" {{ request('department_id') == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                    <a href="{{ route('admin.reports.user-access') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>User / Employee</th>
                        <th>Department & Designation</th>
                        <th>Assigned Role</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Accessible Screens & Permissions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $u->name }} (<code>{{ $u->username }}</code>)</div>
                                <small class="text-muted">{{ $u->employee?->employee_code ?? $u->user_id }}</small>
                            </td>
                            <td>
                                <div>{{ $u->employee?->department?->name ?? $u->department?->name ?? '-' }}</div>
                                <small class="text-muted">{{ $u->employee?->designation ?? '-' }}</small>
                            </td>
                            <td><span class="badge bg-light text-dark border">{{ $u->role?->role_name ?? '-' }}</span></td>
                            <td><span class="badge-status badge-status-{{ strtolower($u->status) }}">{{ $u->user_status ?: $u->status }}</span></td>
                            <td class="small text-muted">{{ $u->last_login_at?->format('d-m-Y H:i') ?? '-' }}</td>
                            <td class="small">
                                @if($u->isSuperAdmin())
                                    <span class="badge bg-success-subtle text-success">Full System Access (All Modules)</span>
                                @elseif($u->role && $u->role->permissions->isNotEmpty())
                                    <span class="badge bg-info-subtle text-info-emphasis">{{ $u->role->permissions->count() }} permissions</span>
                                    <div class="text-muted mt-1">{{ $u->role->permissions->pluck('screen')->unique()->take(8)->implode(', ') }}@if($u->role->permissions->pluck('screen')->unique()->count() > 8)...@endif</div>
                                @else
                                    <span class="text-muted">No module permissions</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-4 text-muted">No user records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="card-footer bg-white py-2">{{ $users->links() }}</div>
        @endif
    </div>
</div>
@endsection
