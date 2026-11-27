@extends('layouts.app')
@section('title', 'User Role Assignment')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="page-title">User Role Assignment</h2>
            <p class="page-subtitle">Assign or update ERP security roles for users, review employee default roles and effective dates.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">User Master</a>
            <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary">Role Master</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card card-sattva">
                <div class="card-header bg-white py-3"><h6 class="mb-0 fw-bold">Assign / Update User Role</h6></div>
                <div class="card-sattva-body p-4">
                    <form action="{{ route('admin.role-assignments.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label required">Select User</label>
                            <select name="user_id" id="assignUserSelect" class="form-select" required>
                                <option value="">-- Select User --</option>
                                @foreach($allUsers as $u)
                                    <option value="{{ $u->id }}"
                                        data-emp-code="{{ $u->employee?->employee_code ?? $u->user_id }}"
                                        data-emp-name="{{ $u->employee?->employee_name ?? $u->name }}"
                                        data-dept="{{ $u->employee?->department?->name ?? $u->department?->name ?? '-' }}"
                                        data-default-role="{{ $u->employee?->defaultRole?->role_name ?? 'Not Configured' }}"
                                        data-default-role-id="{{ $u->employee?->default_role_id ?? '' }}"
                                        data-current-role-id="{{ $u->role_id }}"
                                        {{ old('user_id') == $u->id ? 'selected' : '' }}>
                                        {{ $u->name }} ({{ $u->username }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="p-3 bg-light rounded border small mb-3" id="assignUserMeta">
                            <div><strong>Employee Code:</strong> <span id="metaEmpCode">-</span></div>
                            <div><strong>Employee Name:</strong> <span id="metaEmpName">-</span></div>
                            <div><strong>Department:</strong> <span id="metaDept">-</span></div>
                            <div><strong>Employee Default Role:</strong> <span id="metaDefaultRole" class="badge bg-info-subtle text-info-emphasis">-</span></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label required">Assigned Role</label>
                            <select name="role_id" id="assignRoleSelect" class="form-select" required>
                                <option value="">-- Select Active Role --</option>
                                @foreach($roles as $r)
                                    <option value="{{ $r->id }}" data-perm-count="{{ $r->permissions->count() }}" data-role-code="{{ $r->role_code }}"
                                        {{ old('role_id') == $r->id ? 'selected' : '' }}>
                                        {{ $r->role_name }} ({{ $r->role_code }})
                                    </option>
                                @endforeach
                            </select>
                            <div class="small text-muted mt-1" id="rolePermPreview">Select a role to view permission count.</div>
                        </div>

                        @if($multiRoleEnabled)
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="is_primary" value="1" id="isPrimaryRoleCheck" checked>
                                <label class="form-check-label" for="isPrimaryRoleCheck">Set as Primary Role (uncheck to add secondary role)</label>
                            </div>
                        @endif

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label">Effective From</label>
                                <input type="datetime-local" name="effective_from" class="form-control" value="{{ old('effective_from', now()->format('Y-m-d\TH:i')) }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label">Effective To</label>
                                <input type="datetime-local" name="effective_to" class="form-control" value="{{ old('effective_to') }}">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label required">Assignment Status</label>
                            <select name="assignment_status" class="form-select" required>
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" rows="2" class="form-control" placeholder="Reason for role assignment or change">{{ old('remarks') }}</textarea>
                        </div>

                        <button type="submit" class="btn btn-primary-sattva w-100">Save Role Assignment</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card card-sattva mb-3">
                <div class="card-sattva-body p-3">
                    <form action="{{ route('admin.role-assignments.index') }}" method="GET" class="row g-2 align-items-center">
                        <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search user or employee..."></div>
                        <div class="col-md-4">
                            <select name="role_id" class="form-select">
                                <option value="">All Roles</option>
                                @foreach($roles as $r)
                                    <option value="{{ $r->id }}" {{ request('role_id') == $r->id ? 'selected' : '' }}>{{ $r->role_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                            <a href="{{ route('admin.role-assignments.index') }}" class="btn btn-outline-secondary">Reset</a>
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
                                <th>Default Role</th>
                                <th>Assigned Role(s)</th>
                                <th>Effective Period</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($users as $u)
                                @php $latestMapping = $u->roleMappings->first(); @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $u->name }}</div>
                                        <small class="text-muted">{{ $u->employee?->employee_code ?? $u->user_id }} · {{ $u->employee?->department?->name ?? $u->department?->name ?? '-' }}</small>
                                    </td>
                                    <td class="small">{{ $u->employee?->defaultRole?->role_name ?? '-' }}</td>
                                    <td>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $u->role?->role_name ?? '-' }}</span>
                                        @if($multiRoleEnabled)
                                            @foreach($u->roleMappings->where('is_primary', false)->where('assignment_status', 'Active') as $sec)
                                                <span class="badge bg-light text-dark border ms-1">{{ $sec->role?->role_name }}</span>
                                            @endforeach
                                        @endif
                                    </td>
                                    <td class="small text-muted">
                                        {{ $latestMapping?->effective_from?->format('d-m-Y') ?? '-' }}
                                        @if($latestMapping?->effective_to) → {{ $latestMapping->effective_to->format('d-m-Y') }} @endif
                                    </td>
                                    <td><span class="badge-status badge-status-{{ strtolower($u->status) }}">{{ $u->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-4 text-muted">No users found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($users->hasPages())
                    <div class="card-footer bg-white py-2">{{ $users->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const userSel = document.getElementById('assignUserSelect');
    const roleSel = document.getElementById('assignRoleSelect');
    const preview = document.getElementById('rolePermPreview');

    function updateUserMeta() {
        const opt = userSel?.options[userSel.selectedIndex];
        if (!opt || !opt.value) return;
        document.getElementById('metaEmpCode').textContent = opt.dataset.empCode || '-';
        document.getElementById('metaEmpName').textContent = opt.dataset.empName || '-';
        document.getElementById('metaDept').textContent = opt.dataset.dept || '-';
        document.getElementById('metaDefaultRole').textContent = opt.dataset.defaultRole || 'Not Configured';
        if (roleSel && (opt.dataset.currentRoleId || opt.dataset.defaultRoleId)) {
            roleSel.value = opt.dataset.currentRoleId || opt.dataset.defaultRoleId;
            updateRolePreview();
        }
    }

    function updateRolePreview() {
        const opt = roleSel?.options[roleSel.selectedIndex];
        if (!opt || !opt.value) {
            if (preview) preview.textContent = 'Select a role to view permission count.';
            return;
        }
        const isSuper = (opt.dataset.roleCode || '').toLowerCase() === 'super_admin';
        preview.textContent = isSuper ? 'Super Admin inherently has all permissions.' : ('Configured permissions: ' + (opt.dataset.permCount || 0) + ' action(s) enabled.');
    }

    userSel?.addEventListener('change', updateUserMeta);
    roleSel?.addEventListener('change', updateRolePreview);
});
</script>
@endpush
