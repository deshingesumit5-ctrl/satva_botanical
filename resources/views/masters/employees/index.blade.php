@extends('layouts.app')
@section('title', 'Employee Master')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h2 class="page-title">Employee Master</h2>
            <p class="page-subtitle">Maintain centralized employee directory, department, designation and default security role.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('masters.employees.export') }}" class="btn btn-outline-secondary" data-action="export">
                <i class="bi bi-download me-1"></i> Export CSV
            </a>
            <a href="{{ route('masters.employees.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add Employee
            </a>
        </div>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('masters.employees.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control"
                        placeholder="Search employee code, name, designation, mobile...">
                </div>
                <div class="col-md-2">
                    <select name="department_id" class="form-select">
                        <option value="">All Departments</option>
                        @foreach($departments as $d)
                            <option value="{{ $d->id }}" {{ request('department_id') == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="plant_id" class="form-select">
                        <option value="">All Plants</option>
                        @foreach($plants as $p)
                            <option value="{{ $p->id }}" {{ request('plant_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="employment_status" class="form-select">
                        <option value="">All Status</option>
                        @foreach(['Active', 'Inactive', 'Resigned'] as $st)
                            <option value="{{ $st }}" {{ request('employment_status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                    <a href="{{ route('masters.employees.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="55">#</th>
                        <th>Employee Code</th>
                        <th>Employee Name</th>
                        <th>Department / Plant</th>
                        <th>Designation</th>
                        <th>Default Role</th>
                        <th>Contact</th>
                        <th>Login Account</th>
                        <th>Status</th>
                        <th width="140" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($employees as $idx => $emp)
                        <tr>
                            <td>{{ $employees->firstItem() + $idx }}</td>
                            <td class="fw-bold text-success">{{ $emp->employee_code }}</td>
                            <td class="fw-semibold text-dark">
                                <div>{{ $emp->employee_name }}</div>
                                @if($emp->joining_date)<small class="text-muted">Joined {{ $emp->joining_date->format('d-m-Y') }}</small>@endif
                            </td>
                            <td>
                                <div>{{ $emp->department?->name ?? '-' }}</div>
                                @if($emp->plant)<small class="text-muted">{{ $emp->plant->name }}</small>@endif
                            </td>
                            <td>{{ $emp->designation ?: '-' }}</td>
                            <td>
                                @if($emp->defaultRole)
                                    <span class="badge bg-light text-dark border">{{ $emp->defaultRole->role_name }}</span>
                                @else
                                    <span class="text-muted small">-</span>
                                @endif
                            </td>
                            <td>
                                <div>{{ $emp->mobile ?: '-' }}</div>
                                @if($emp->email)<small class="text-muted">{{ $emp->email }}</small>@endif
                            </td>
                            <td>
                                @if($emp->user)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">{{ $emp->user->username }}</span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">No Login</span>
                                @endif
                            </td>
                            <td>
                                <form action="{{ route('masters.employees.toggle-status', $emp) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="button" class="border-0 bg-transparent p-0"
                                        onclick="confirmAction('Toggle status for {{ $emp->employee_name }}?', this.closest('form'))">
                                        @php
                                            $badgeCls = match($emp->employment_status) {
                                                'Active' => 'badge-status-active',
                                                'Resigned' => 'badge-status-inactive bg-danger-subtle text-danger',
                                                default => 'badge-status-inactive',
                                            };
                                        @endphp
                                        <span class="badge-status {{ $badgeCls }}">{{ $emp->employment_status }}</span>
                                    </button>
                                </form>
                            </td>
                            <td class="text-end">
                                <a href="{{ route('masters.employees.show', $emp) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"><i class="bi bi-eye"></i></a>
                                <a href="{{ route('masters.employees.edit', $emp) }}" class="btn btn-sm btn-icon btn-outline-primary me-1" title="Edit"><i class="bi bi-pencil"></i></a>
                                <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                    data-url="{{ route('masters.employees.destroy', $emp) }}" data-name="{{ $emp->employee_name }}" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center py-4 text-muted">No employees found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($employees->hasPages())
            <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                <span class="text-muted small">Showing {{ $employees->firstItem() }} to {{ $employees->lastItem() }} of {{ $employees->total() }}</span>
                {{ $employees->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
