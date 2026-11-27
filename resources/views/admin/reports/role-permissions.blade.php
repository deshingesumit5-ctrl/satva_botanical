@extends('layouts.app')
@section('title', 'Role & Permission Report')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="page-title">Role & Permission Report</h2>
            <p class="page-subtitle">View role-wise configured menus, supported actions and allowed permissions.</p>
        </div>
        <div class="d-flex gap-2">
            <form action="{{ route('admin.reports.role-permissions') }}" method="GET" class="d-flex align-items-center gap-2">
                <select name="role_id" class="form-select" onchange="this.form.submit()">
                    @foreach($roles as $r)
                        <option value="{{ $r->id }}" {{ $selectedRole && $selectedRole->id === $r->id ? 'selected' : '' }}>
                            {{ $r->role_name }} ({{ $r->users_count }} users)
                        </option>
                    @endforeach
                </select>
            </form>
            @if($selectedRole)
                <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-outline-secondary" data-action="export">
                    <i class="bi bi-download me-1"></i> Export CSV
                </a>
            @endif
        </div>
    </div>

    @if($selectedRole)
        @php
            $isSuper = $selectedRole->is_system_role || strtolower((string) $selectedRole->role_code) === 'super_admin';
            $assignedSet = $isSuper ? [] : array_flip($selectedRole->permissions->pluck('code')->all());
        @endphp
        <div class="card card-sattva">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div>
                    <span class="fw-bold">{{ $selectedRole->role_name }}</span>
                    <code class="ms-2">{{ $selectedRole->role_code }}</code>
                    <span class="badge-status badge-status-{{ strtolower($selectedRole->status) }} ms-2">{{ $selectedRole->status }}</span>
                </div>
                <span class="text-muted small">Assigned Users: {{ $selectedRole->users_count }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Section</th>
                            <th>Menu / Screen</th>
                            <th>Supported Actions</th>
                            <th>Allowed Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sections as $sectionName => $items)
                            @foreach($items as $item)
                                @php
                                    $allowed = $isSuper
                                        ? $item['actions']
                                        : array_values(array_filter($item['actions'], fn ($a) => isset($assignedSet["{$item['key']}.{$a}"])));
                                @endphp
                                <tr>
                                    <td class="text-muted small fw-semibold">{{ $sectionName }}</td>
                                    <td class="fw-semibold">{{ $item['label'] }}</td>
                                    <td class="small text-muted">{{ implode(', ', $item['actions']) }}</td>
                                    <td>
                                        @forelse($allowed as $act)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle me-1">{{ $actions[$act] ?? $act }}</span>
                                        @empty
                                            <span class="text-muted small">None</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
