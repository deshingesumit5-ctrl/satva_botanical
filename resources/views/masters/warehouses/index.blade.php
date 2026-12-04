@extends('layouts.app')
@section('title', 'Warehouse Master')
@section('content')
    @php
        $curSort = request('sort', 'id');
        $curDir = request('dir', 'desc');
        $sortUrl = function (string $col) use ($curSort, $curDir) {
            $nextDir = ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc';
            return route('masters.warehouses.index', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
        };
        $sortIcon = function (string $col) use ($curSort, $curDir) {
            if ($curSort !== $col) {
                return '<i class="bi bi-arrow-down-up text-muted ms-1" style="font-size: 0.7rem;"></i>';
            }
            return $curDir === 'asc'
                ? '<i class="bi bi-sort-up text-success ms-1"></i>'
                : '<i class="bi bi-sort-down text-success ms-1"></i>';
        };
    @endphp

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
                    <div class="col-md-3">
                        <select name="warehouse_type_id" class="form-select">
                            <option value="">All Types</option>
                            @foreach($warehouseTypes as $wt)
                                <option value="{{ $wt->id }}" {{ (string) request('warehouse_type_id') === (string) $wt->id ? 'selected' : '' }}>{{ $wt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="state_id" class="form-select" data-searchable="1">
                            <option value="">All States</option>
                            @foreach($states as $st)
                                <option value="{{ $st->id }}" {{ (string) request('state_id') === (string) $st->id ? 'selected' : '' }}>{{ $st->state_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <input type="text" name="city" value="{{ request('city') }}" class="form-control" placeholder="Filter by city...">
                    </div>

                    <div class="col-md-3">
                        <select name="detailed_location_tracking" class="form-select">
                            <option value="">All Tracking</option>
                            <option value="1" {{ request('detailed_location_tracking') === '1' ? 'selected' : '' }}>Detailed Tracking: Yes</option>
                            <option value="0" {{ request('detailed_location_tracking') === '0' ? 'selected' : '' }}>Detailed Tracking: No</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="storage_configuration_status" class="form-select">
                            <option value="">All Config Status</option>
                            @foreach(['Not Configured', 'Draft', 'Configured'] as $cfgOpt)
                                <option value="{{ $cfgOpt }}" {{ request('storage_configuration_status') === $cfgOpt ? 'selected' : '' }}>{{ $cfgOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="is_default" class="form-select">
                            <option value="">All Default</option>
                            <option value="1" {{ request('is_default') === '1' ? 'selected' : '' }}>Default: Yes</option>
                            <option value="0" {{ request('is_default') === '0' ? 'selected' : '' }}>Default: No</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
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
                            <th><a href="{{ $sortUrl('code') }}" class="text-decoration-none text-reset">Code{!! $sortIcon('code') !!}</a></th>
                            <th><a href="{{ $sortUrl('name') }}" class="text-decoration-none text-reset">Warehouse Name{!! $sortIcon('name') !!}</a></th>
                            <th><a href="{{ $sortUrl('type') }}" class="text-decoration-none text-reset">Type{!! $sortIcon('type') !!}</a></th>
                            <th><a href="{{ $sortUrl('city') }}" class="text-decoration-none text-reset">City{!! $sortIcon('city') !!}</a></th>
                            <th><a href="{{ $sortUrl('state') }}" class="text-decoration-none text-reset">State{!! $sortIcon('state') !!}</a></th>
                            <th><a href="{{ $sortUrl('detailed_location_tracking') }}" class="text-decoration-none text-reset">Location Tracking{!! $sortIcon('detailed_location_tracking') !!}</a></th>
                            <th><a href="{{ $sortUrl('storage_configuration_status') }}" class="text-decoration-none text-reset">Config Status{!! $sortIcon('storage_configuration_status') !!}</a></th>
                            <th><a href="{{ $sortUrl('is_default') }}" class="text-decoration-none text-reset">Default{!! $sortIcon('is_default') !!}</a></th>
                            <th><a href="{{ $sortUrl('status') }}" class="text-decoration-none text-reset">Status{!! $sortIcon('status') !!}</a></th>
                            <th><a href="{{ $sortUrl('created_at') }}" class="text-decoration-none text-reset">Created Date{!! $sortIcon('created_at') !!}</a></th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($warehouses as $w)
                            <tr>
                                <td class="fw-bold text-nowrap">
                                    <a href="{{ route('masters.warehouses.show', $w) }}" class="text-decoration-none text-dark">{{ $w->code }}</a>
                                </td>
                                <td>{{ $w->name }}</td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis px-2 py-1 rounded-pill">{{ $w->display_type }}</span></td>
                                <td class="small">{{ $w->city ?: '-' }}</td>
                                <td class="small">{{ $w->state?->state_name ?? '-' }}</td>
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
                                <td class="small text-nowrap text-muted">{{ $w->created_at?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('masters.warehouses.show', $w) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="{{ route('masters.warehouses.edit', $w) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form action="{{ route('masters.warehouses.toggle-status', $w) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="button"
                                                class="btn btn-sm btn-icon {{ $w->status === 'Active' ? 'text-warning' : 'text-success' }}"
                                                data-action="edit"
                                                title="{{ $w->status === 'Active' ? 'Deactivate' : 'Activate' }}"
                                                onclick="confirmAction('{{ $w->status === 'Active' ? 'Deactivate' : 'Activate' }} warehouse {{ addslashes($w->name) }}?', this.closest('form'), { title: '{{ $w->status === 'Active' ? 'Deactivate Warehouse' : 'Activate Warehouse' }}', confirmText: 'Yes, {{ $w->status === 'Active' ? 'Deactivate' : 'Activate' }}', confirmBtnClass: '{{ $w->status === 'Active' ? 'btn-warning rounded-pill' : 'btn-success rounded-pill' }}' })">
                                                <i class="bi {{ $w->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                            data-url="{{ route('masters.warehouses.destroy', $w) }}" data-name="{{ $w->name }}"
                                            title="Delete"><i class="bi bi-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center py-4 text-muted">No warehouses configured.</td>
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
