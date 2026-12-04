@extends('layouts.app')
@section('title', 'Role Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Role Master</h2>
                <p class="page-subtitle">Configure system roles, categories and module access permissions.</p>
            </div>
            <div class="d-flex gap-2">
                @if(auth()->user() && auth()->user()->hasPermission('admin.permissions.view'))
                    <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-grid-3x3-gap me-1"></i> Permission Matrix
                    </a>
                @endif
                @if(auth()->user() && auth()->user()->hasPermission('admin.roles.add'))
                    <a href="{{ route('admin.roles.create') }}" class="btn btn-primary-sattva">
                        <i class="bi bi-plus-lg me-1"></i> Add Role
                    </a>
                @endif
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('admin.roles.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search role name, code, description...">
                    </div>
                    <div class="col-md-3">
                        <select name="role_category" class="form-select">
                            <option value="">All Categories</option>
                            @foreach(['Administrative', 'Departmental', 'Custom'] as $cat)
                                <option value="{{ $cat }}" {{ request('role_category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="50">#</th>
                            <th>Role Name</th>
                            <th>Code & Category</th>
                            <th>Description</th>
                            <th>Permissions</th>
                            <th>Assigned Users</th>
                            <th>Status</th>
                            <th width="200" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($roles as $idx => $r)
                            <tr>
                                <td>{{ $roles->firstItem() + $idx }}</td>
                                <td class="fw-semibold text-dark">{{ $r->role_name ?? $r->name }}</td>
                                <td>
                                    <code>{{ $r->role_code ?? $r->code }}</code>
                                    @if($r->role_category)<div class="small text-muted">{{ $r->role_category }}</div>@endif
                                </td>
                                <td class="text-muted small">{{ $r->description ?? '-' }}</td>
                                <td>
                                    @if(in_array(strtolower((string) ($r->role_code ?? $r->code)), ['super_admin', 'super admin'], true))
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">All Permissions</span>
                                    @else
                                        <span class="badge bg-light text-dark border">{{ $r->permissions_count ?? $r->permissions()->count() }} Assigned</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border">{{ $r->users_count ?? $r->users()->count() }} Users</span>
                                </td>
                                <td>
                                    <span class="badge-status badge-status-{{ strtolower($r->status) }}">{{ $r->status }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('admin.roles.show', $r) }}"
                                            class="btn btn-sm btn-icon btn-outline-secondary" title="View">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        @if(auth()->user() && auth()->user()->hasPermission('admin.roles.edit'))
                                            <a href="{{ route('admin.roles.edit', $r) }}"
                                                class="btn btn-sm btn-icon btn-action-edit" title="Edit Role">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        @endif
                                        @if(auth()->user() && auth()->user()->hasPermission('admin.roles.delete') && !$r->is_system_role && !in_array($r->role_code ?? $r->code, ['super_admin', 'super-admin', 'admin']))
                                            <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                                data-url="{{ route('admin.roles.destroy', $r) }}"
                                                data-name="{{ $r->role_name ?? $r->name }}" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        @endif
                                        @if(auth()->user() && auth()->user()->hasPermission('admin.permissions.view'))
                                            <a href="{{ route('admin.permissions.index', ['role_id' => $r->id]) }}"
                                                class="btn btn-sm btn-icon btn-outline-info" title="Configure Matrix">
                                                <i class="bi bi-shield-lock"></i>
                                            </a>
                                        @endif
                                        @if(auth()->user() && auth()->user()->hasPermission('admin.roles.add'))
                                            <form action="{{ route('admin.roles.duplicate', $r) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-icon btn-outline-secondary" title="Duplicate Role">
                                                    <i class="bi bi-copy"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">No roles found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($roles->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $roles->firstItem() }} to {{ $roles->lastItem() }} of {{ $roles->total() }}</span>
                    {{ $roles->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
