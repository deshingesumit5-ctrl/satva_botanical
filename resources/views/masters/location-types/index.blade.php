@extends('layouts.app')
@section('title', 'Storage Level / Location Type Master')
@section('content')
    @php
        $allowedSorts = ['code', 'name', 'hierarchy_sequence', 'status', 'created_at'];
        $curSort = in_array(request('sort'), $allowedSorts, true) ? request('sort') : 'hierarchy_sequence';
        $curDir = request('dir') === 'desc' ? 'desc' : 'asc';
        $sortUrl = function (string $col) use ($curSort, $curDir) {
            $nextDir = ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc';
            return route('masters.location-types.index', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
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
                <h2 class="page-title">Storage Level / Location Type Master</h2>
                <p class="page-subtitle">Define dynamic warehouse hierarchy levels (Rack, Floor, Bin, Pallet, Tank, or custom levels).</p>
            </div>
            <a href="{{ route('masters.location-types.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add Location Type
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.location-types.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code, name, description...">
                    </div>
                    <div class="col-md-3">
                        <select name="parent_filter" class="form-select">
                            <option value="">All Parent Levels</option>
                            <option value="root" {{ request('parent_filter') === 'root' ? 'selected' : '' }}>Warehouse (Root Level)</option>
                            @foreach($parentOptions as $po)
                                <option value="{{ $po->id }}" {{ (string) request('parent_filter') === (string) $po->id ? 'selected' : '' }}>{{ $po->name }} ({{ $po->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.location-types.index') }}" class="btn btn-outline-secondary">Reset</a>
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
                            <th><a href="{{ $sortUrl('name') }}" class="text-decoration-none text-reset">Location Type Name{!! $sortIcon('name') !!}</a></th>
                            <th>Parent Type</th>
                            <th class="text-center"><a href="{{ $sortUrl('hierarchy_sequence') }}" class="text-decoration-none text-reset">Seq{!! $sortIcon('hierarchy_sequence') !!}</a></th>
                            <th class="text-center">Children</th>
                            <th class="text-center">Multi Child</th>
                            <th class="text-center">Inv Storage</th>
                            <th><a href="{{ $sortUrl('status') }}" class="text-decoration-none text-reset">Status{!! $sortIcon('status') !!}</a></th>
                            <th class="text-nowrap"><a href="{{ $sortUrl('created_at') }}" class="text-decoration-none text-reset">Created Date{!! $sortIcon('created_at') !!}</a></th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($locationTypes as $lt)
                            <tr>
                                <td class="fw-bold"><a href="{{ route('masters.location-types.show', $lt) }}" class="text-decoration-none text-dark">{{ $lt->code }}</a></td>
                                <td>{{ $lt->name }}</td>
                                <td class="small">{{ $lt->parentType?->name ?? 'Warehouse (Root)' }}</td>
                                <td class="text-center">{{ $lt->hierarchy_sequence }}</td>
                                <td class="text-center"><span class="badge {{ $lt->can_have_children ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted' }}">{{ $lt->can_have_children ? 'Yes' : 'No' }}</span></td>
                                <td class="text-center"><span class="badge {{ $lt->allow_multiple_children ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted' }}">{{ $lt->allow_multiple_children ? 'Yes' : 'No' }}</span></td>
                                <td class="text-center"><span class="badge {{ $lt->allow_inventory_storage ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">{{ $lt->allow_inventory_storage ? 'Yes' : 'No' }}</span></td>
                                <td><x-status-badge :status="$lt->status" /></td>
                                <td class="small text-nowrap text-muted">{{ $lt->created_at?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('masters.location-types.show', $lt) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                        <a href="{{ route('masters.location-types.edit', $lt) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                        <form action="{{ route('masters.location-types.toggle-status', $lt) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="button"
                                                class="btn btn-sm btn-icon {{ $lt->status === 'Active' ? 'text-warning' : 'text-success' }}"
                                                data-action="edit"
                                                title="{{ $lt->status === 'Active' ? 'Deactivate' : 'Activate' }}"
                                                onclick="confirmAction('{{ $lt->status === 'Active' ? 'Deactivate' : 'Activate' }} location type {{ addslashes($lt->name) }}?', this.closest('form'), { title: '{{ $lt->status === 'Active' ? 'Deactivate Location Type' : 'Activate Location Type' }}', confirmText: 'Yes, {{ $lt->status === 'Active' ? 'Deactivate' : 'Activate' }}', confirmBtnClass: '{{ $lt->status === 'Active' ? 'btn-warning rounded-pill' : 'btn-success rounded-pill' }}' })">
                                                <i class="bi {{ $lt->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.location-types.destroy', $lt) }}" data-name="{{ $lt->name }}" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center py-4 text-muted">No location types found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($locationTypes->hasPages())
                <div class="p-3 border-top">{{ $locationTypes->links() }}</div>
            @endif
        </div>
    </div>
@endsection
