@extends('layouts.app')
@section('title', 'Location Structure Configuration')
@section('content')
    @php
        $curSort = request('sort', 'id');
        $curDir = request('dir', 'desc');
        $sortUrl = function (string $col) use ($curSort, $curDir) {
            $nextDir = ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc';
            return route('masters.location-structures.index', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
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
                <h2 class="page-title">Location Structure Configuration</h2>
                <p class="page-subtitle">Configure warehouse-specific dynamic storage hierarchies and expected location counts.</p>
            </div>
            <a href="{{ route('masters.location-structures.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Configure Structure
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.location-structures.index') }}" method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                    <div style="flex: 1 1 220px;">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search config code, name, warehouse...">
                    </div>
                    <div style="flex: 1 1 210px;">
                        <x-multi-warehouse-picker
                            name="warehouse_ids"
                            :warehouses="$warehouses"
                            :selected="$selectedWarehouseIds ?? []"
                            placeholder="All Warehouses"
                        />
                    </div>
                    <div style="flex: 0 1 135px;">
                        <select name="version_number" class="form-select">
                            <option value="">All Versions</option>
                            @foreach($versions ?? [] as $ver)
                                <option value="{{ $ver }}" {{ (string) request('version_number') === (string) $ver ? 'selected' : '' }}>V{{ $ver }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 0 1 150px;">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            @foreach(['Draft', 'Confirmed', 'Active', 'Inactive'] as $st)
                                <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 0 1 165px;">
                        <input type="date" name="created_date" value="{{ request('created_date') }}" class="form-control" title="Created Date">
                    </div>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="submit" class="btn btn-dark-filter">Filter</button>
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
                            <th><a href="{{ $sortUrl('configuration_code') }}" class="text-decoration-none text-reset">Config Code{!! $sortIcon('configuration_code') !!}</a></th>
                            <th><a href="{{ $sortUrl('configuration_name') }}" class="text-decoration-none text-reset">Configuration Name{!! $sortIcon('configuration_name') !!}</a></th>
                            <th><a href="{{ $sortUrl('warehouse_code') }}" class="text-decoration-none text-reset">Warehouse Code{!! $sortIcon('warehouse_code') !!}</a></th>
                            <th><a href="{{ $sortUrl('warehouse_name') }}" class="text-decoration-none text-reset">Warehouse Name{!! $sortIcon('warehouse_name') !!}</a></th>
                            <th class="text-center"><a href="{{ $sortUrl('version_number') }}" class="text-decoration-none text-reset">Version{!! $sortIcon('version_number') !!}</a></th>
                            <th class="text-center"><a href="{{ $sortUrl('total_levels') }}" class="text-decoration-none text-reset">Levels{!! $sortIcon('total_levels') !!}</a></th>
                            <th class="text-end"><a href="{{ $sortUrl('expected_location_count') }}" class="text-decoration-none text-reset">Expected Locations{!! $sortIcon('expected_location_count') !!}</a></th>
                            <th class="text-end"><a href="{{ $sortUrl('generated_locations') }}" class="text-decoration-none text-reset">Generated Locations{!! $sortIcon('generated_locations') !!}</a></th>
                            <th><a href="{{ $sortUrl('status') }}" class="text-decoration-none text-reset">Status{!! $sortIcon('status') !!}</a></th>
                            <th><a href="{{ $sortUrl('created_by') }}" class="text-decoration-none text-reset">Created By{!! $sortIcon('created_by') !!}</a></th>
                            <th><a href="{{ $sortUrl('created_at') }}" class="text-decoration-none text-reset">Created Date{!! $sortIcon('created_at') !!}</a></th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($structures as $s)
                            @php
                                $badgeCls = match($s->status) {
                                    'Active' => 'bg-success-subtle text-success-emphasis',
                                    'Confirmed' => 'bg-info-subtle text-info-emphasis',
                                    'Draft' => 'bg-warning-subtle text-warning-emphasis',
                                    default => 'bg-secondary-subtle text-secondary-emphasis',
                                };
                                $genCount = (int) ($s->storage_locations_count ?? 0);
                            @endphp
                            <tr>
                                <td class="fw-bold text-nowrap"><a href="{{ route('masters.location-structures.show', $s) }}" class="text-decoration-none text-dark">{{ $s->configuration_code }}</a></td>
                                <td>{{ $s->configuration_name }}</td>
                                <td class="small text-nowrap">{{ $s->warehouse?->code ?? '-' }}</td>
                                <td class="small">{{ $s->warehouse?->name ?? '-' }}</td>
                                <td class="text-center">V{{ $s->version_number }}</td>
                                <td class="text-center">{{ $s->total_levels }}</td>
                                <td class="text-end fw-semibold text-success">{{ number_format($s->expected_location_count) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($genCount) }}</td>
                                <td><span class="badge {{ $badgeCls }}">{{ $s->status }}</span></td>
                                <td class="small text-nowrap">{{ $s->createdByUser?->name ?? '-' }}</td>
                                <td class="small text-nowrap">{{ $s->created_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('masters.location-structures.show', $s) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                        <a href="{{ route('masters.location-structures.edit', $s) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.location-structures.destroy', $s) }}" data-name="{{ $s->configuration_name }} ({{ $s->configuration_code }})" title="Delete"><i class="bi bi-trash"></i></button>
                                        @if($s->isDraft())
                                            <form action="{{ route('masters.location-structures.confirm', $s) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="return_to" value="index">
                                                <button type="submit" class="btn btn-sm btn-icon text-info" title="Confirm"><i class="bi bi-check-circle"></i></button>
                                            </form>
                                        @endif
                                        @if(in_array($s->status, ['Draft', 'Confirmed'], true))
                                            <form action="{{ route('masters.location-structures.activate', $s) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="return_to" value="index">
                                                <button type="submit" class="btn btn-sm btn-icon text-success" title="Activate"><i class="bi bi-play-circle"></i></button>
                                            </form>
                                        @elseif($s->status === 'Active')
                                            <form action="{{ route('masters.location-structures.deactivate', $s) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="return_to" value="index">
                                                <button type="submit" class="btn btn-sm btn-icon text-warning" title="Deactivate"><i class="bi bi-pause-circle"></i></button>
                                            </form>
                                        @endif
                                        <a href="{{ route('masters.bulk-locations.index', ['warehouse_id' => $s->warehouse_id]) }}" class="btn btn-sm btn-icon text-primary" title="View Generation Summary"><i class="bi bi-grid-3x3-gap"></i></a>
                                        @if($genCount > 0)
                                            <a href="{{ route('masters.locations.index', ['warehouse_id' => $s->warehouse_id]) }}" class="btn btn-sm btn-icon text-secondary" title="View Generated Locations"><i class="bi bi-geo-alt"></i></a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="12" class="text-center py-4 text-muted">No warehouse location structures configured yet.</td></tr>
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
