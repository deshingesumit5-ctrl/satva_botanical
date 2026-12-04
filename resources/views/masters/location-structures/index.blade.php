@extends('layouts.app')
@section('title', 'Location Structure Configuration')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Location Structure Configuration</h2>
                <p class="page-subtitle">Configure warehouse-specific dynamic storage hierarchies and expected location counts.</p>
            </div>
            <a href="{{ route('masters.location-structures.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Configure Structure
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.location-structures.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search config code, name, warehouse..."></div>
                    <div class="col-md-3">
                        <select name="warehouse_id" class="form-select">
                            <option value="">All Warehouses</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (string) request('warehouse_id') === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            @foreach(['Draft', 'Confirmed', 'Active', 'Inactive'] as $st)
                                <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.location-structures.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Config Code</th>
                            <th>Configuration Name</th>
                            <th>Warehouse</th>
                            <th class="text-center">Version</th>
                            <th class="text-center">Levels</th>
                            <th class="text-end">Expected Locations</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($structures as $s)
                            <tr>
                                <td class="fw-bold"><a href="{{ route('masters.location-structures.show', $s) }}" class="text-decoration-none text-dark">{{ $s->configuration_code }}</a></td>
                                <td>{{ $s->configuration_name }}</td>
                                <td class="small">{{ $s->warehouse?->code }} - {{ $s->warehouse?->name }}</td>
                                <td class="text-center">V{{ $s->version_number }}</td>
                                <td class="text-center">{{ $s->total_levels }}</td>
                                <td class="text-end fw-semibold text-success">{{ number_format($s->expected_location_count) }}</td>
                                <td>
                                    @php
                                        $badgeCls = match($s->status) {
                                            'Active' => 'bg-success-subtle text-success-emphasis',
                                            'Confirmed' => 'bg-info-subtle text-info-emphasis',
                                            'Draft' => 'bg-warning-subtle text-warning-emphasis',
                                            default => 'bg-secondary-subtle text-secondary-emphasis',
                                        };
                                    @endphp
                                    <span class="badge {{ $badgeCls }}">{{ $s->status }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('masters.location-structures.show', $s) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                        <a href="{{ route('masters.location-structures.edit', $s) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.location-structures.destroy', $s) }}" data-name="{{ $s->configuration_name }} ({{ $s->configuration_code }})" title="Delete"><i class="bi bi-trash"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center py-4 text-muted">No warehouse location structures configured yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($structures->hasPages())
                <div class="p-3 border-top">{{ $structures->links() }}</div>
            @endif
        </div>
    </div>
@endsection
