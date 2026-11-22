@extends('layouts.app')
@section('title', 'Warehouse Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Warehouse Master</h2>
                <p class="page-subtitle">Manage warehouses, configurable types, default warehouse, and detailed location tracking settings.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.warehouses.create') }}" class="btn btn-primary-sattva">
                    <i class="bi bi-plus-lg me-1"></i> Add Warehouse
                </a>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.warehouses.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code, name, city...">
                    </div>
                    <div class="col-md-2">
                        <select name="warehouse_type_id" class="form-select">
                            <option value="">All Types</option>
                            @foreach($warehouseTypes as $wt)
                                <option value="{{ $wt->id }}" {{ (string) request('warehouse_type_id') === (string) $wt->id ? 'selected' : '' }}>{{ $wt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="state_id" class="form-select">
                            <option value="">All States</option>
                            @foreach($states as $st)
                                <option value="{{ $st->id }}" {{ (string) request('state_id') === (string) $st->id ? 'selected' : '' }}>{{ $st->state_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="detailed_location_tracking" class="form-select">
                            <option value="">All Tracking</option>
                            <option value="1" {{ request('detailed_location_tracking') === '1' ? 'selected' : '' }}>Detailed Tracking: Yes</option>
                            <option value="0" {{ request('detailed_location_tracking') === '0' ? 'selected' : '' }}>Detailed Tracking: No</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <select name="status" class="form-select">
                            <option value="">Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.warehouses.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Code</th>
                            <th>Warehouse Name</th>
                            <th>Type</th>
                            <th>City / State</th>
                            <th>Location Tracking</th>
                            <th>Config Status</th>
                            <th>Default</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($warehouses as $w)
                            <tr>
                                <td class="fw-bold">
                                    <a href="{{ route('masters.warehouses.show', $w) }}" class="text-decoration-none text-dark">{{ $w->code }}</a>
                                </td>
                                <td>{{ $w->name }}</td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis px-2 py-1 rounded-pill">{{ $w->display_type }}</span></td>
                                <td class="small">{{ $w->city ? $w->city . ($w->state ? ', ' . $w->state->state_name : '') : ($w->state?->state_name ?? '-') }}</td>
                                <td>
                                    @if($w->detailed_location_tracking)
                                        <span class="badge bg-success-subtle text-success-emphasis">Yes</span>
                                    @else
                                        <span class="badge bg-light text-muted">No (WH Level)</span>
                                    @endif
                                </td>
                                <td class="small">
                                    {{ $w->detailed_location_tracking ? ($w->storage_configuration_status ?? 'Not Configured') : 'Not Applicable' }}
                                </td>
                                <td>
                                    @if($w->is_default)
                                        <span class="badge bg-success text-white">Default</span>
                                    @else
                                        <span class="text-muted small">No</span>
                                    @endif
                                </td>
                                <td><x-status-badge :status="$w->status" /></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('masters.warehouses.show', $w) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View Details">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="{{ route('masters.warehouses.edit', $w) }}" class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="{{ route('masters.warehouses.toggle-status', $w) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-icon {{ $w->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }} me-1"
                                            title="{{ $w->status === 'Active' ? 'Deactivate' : 'Activate' }}">
                                            <i class="bi {{ $w->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                        </button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                        data-url="{{ route('masters.warehouses.destroy', $w) }}" data-name="{{ $w->name }}"
                                        title="Delete"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center py-4 text-muted">No warehouses configured.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($warehouses->hasPages())
                <div class="p-3 border-top">{{ $warehouses->links() }}</div>
            @endif
        </div>
    </div>
@endsection
