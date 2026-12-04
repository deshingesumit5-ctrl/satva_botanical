@extends('layouts.app')
@section('title', 'Bulk Location Generation')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Bulk Location Generation</h2>
                <p class="page-subtitle">Generate physical storage locations dynamically from confirmed warehouse hierarchy configurations.</p>
            </div>
            <a href="{{ route('masters.bulk-locations.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> New Generation
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.bulk-locations.index') }}" method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                    <div style="flex: 1 1 220px;">
                        <select name="warehouse_id" class="form-select">
                            <option value="">All Warehouses</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (string) request('warehouse_id') === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 0 1 140px;">
                        <select name="configuration_version" class="form-select">
                            <option value="">All Versions</option>
                            @foreach($versions ?? [] as $ver)
                                <option value="{{ $ver }}" {{ (string) request('configuration_version') === (string) $ver ? 'selected' : '' }}>V{{ $ver }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 1 1 180px;">
                        <select name="generation_type" class="form-select">
                            <option value="">All Generation Types</option>
                            <option value="Initial" {{ request('generation_type') === 'Initial' ? 'selected' : '' }}>Initial Generation</option>
                            <option value="Incremental" {{ request('generation_type') === 'Incremental' ? 'selected' : '' }}>Incremental Generation</option>
                        </select>
                    </div>
                    <div style="flex: 1 1 160px;">
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            @foreach(['Draft', 'Preview', 'Queued', 'Processing', 'Completed', 'Partially Failed', 'Failed', 'Cancelled'] as $st)
                                <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex: 0 1 165px;">
                        <input type="date" name="generation_date" value="{{ request('generation_date') }}" class="form-control" title="Generation Date">
                    </div>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="submit" class="btn btn-dark-filter">Filter</button>
                        <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        @php
            $curSort = request('sort', 'id');
            $curDir = request('dir', 'desc');
            $sortUrl = function (string $col) use ($curSort, $curDir) {
                $nextDir = ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc';
                return route('masters.bulk-locations.index', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
            };
        @endphp

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><a href="{{ $sortUrl('generation_code') }}" class="text-decoration-none text-reset">Gen ID</a></th>
                            <th>Warehouse Code</th>
                            <th>Warehouse Name</th>
                            <th>Configuration Name</th>
                            <th class="text-center"><a href="{{ $sortUrl('configuration_version') }}" class="text-decoration-none text-reset">Version</a></th>
                            <th><a href="{{ $sortUrl('generation_type') }}" class="text-decoration-none text-reset">Type</a></th>
                            <th><a href="{{ $sortUrl('generation_scope') }}" class="text-decoration-none text-reset">Scope</a></th>
                            <th class="text-end"><a href="{{ $sortUrl('expected_count') }}" class="text-decoration-none text-reset">Expected</a></th>
                            <th class="text-end"><a href="{{ $sortUrl('generated_count') }}" class="text-decoration-none text-reset">Generated</a></th>
                            <th class="text-end"><a href="{{ $sortUrl('failed_count') }}" class="text-decoration-none text-reset">Failed</a></th>
                            <th><a href="{{ $sortUrl('status') }}" class="text-decoration-none text-reset">Status</a></th>
                            <th>Generated By</th>
                            <th><a href="{{ $sortUrl('started_at') }}" class="text-decoration-none text-reset">Started At</a></th>
                            <th><a href="{{ $sortUrl('completed_at') }}" class="text-decoration-none text-reset">Completed At</a></th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            @php
                                $badgeCls = match ($log->status) {
                                    'Completed' => 'bg-success-subtle text-success-emphasis',
                                    'Preview' => 'bg-info-subtle text-info-emphasis',
                                    'Partially Failed', 'Failed' => 'bg-danger-subtle text-danger-emphasis',
                                    'Draft', 'Cancelled' => 'bg-secondary-subtle text-secondary-emphasis',
                                    default => 'bg-warning-subtle text-warning-emphasis',
                                };
                                $scopeTxt = $log->generation_scope === 'Selected Parent' ? 'Selected Parent Location' : $log->generation_scope;
                            @endphp
                            <tr>
                                <td class="fw-bold text-nowrap"><a href="{{ route('masters.bulk-locations.show', $log) }}" class="text-decoration-none text-dark">{{ $log->generation_code }}</a></td>
                                <td class="small text-nowrap">{{ $log->warehouse?->code ?? '-' }}</td>
                                <td class="small">{{ $log->warehouse?->name ?? '-' }}</td>
                                <td class="small">{{ $log->structure?->configuration_name ?? '-' }}</td>
                                <td class="small text-center">V{{ $log->configuration_version }}</td>
                                <td class="small text-nowrap">{{ $log->generation_type }}</td>
                                <td class="small">{{ $scopeTxt }}</td>
                                <td class="text-end">{{ number_format($log->expected_count) }}</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($log->generated_count) }}</td>
                                <td class="text-end {{ $log->failed_count > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ number_format($log->failed_count) }}</td>
                                <td><span class="badge {{ $badgeCls }}">{{ $log->status }}</span></td>
                                <td class="small">{{ $log->generatedByUser?->name ?? '-' }}</td>
                                <td class="small text-nowrap">{{ $log->started_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                <td class="small text-nowrap">{{ $log->completed_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('masters.bulk-locations.show', $log) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                        <a href="{{ route('masters.bulk-locations.edit', $log) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.bulk-locations.destroy', $log) }}" data-name="{{ $log->generation_code }}" title="Delete"><i class="bi bi-trash"></i></button>
                                        @if(in_array($log->status, ['Draft', 'Preview'], true))
                                            <form action="{{ route('masters.bulk-locations.start', $log) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-icon text-success" title="Start Generation"><i class="bi bi-play-fill"></i></button>
                                            </form>
                                        @endif
                                        @if($log->failed_count > 0)
                                            <form action="{{ route('masters.bulk-locations.retry', $log) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-icon text-warning" title="Retry Failed"><i class="bi bi-arrow-repeat"></i></button>
                                            </form>
                                        @endif
                                        @if((int) $log->generated_count > 0)
                                            <a href="{{ route('masters.locations.index', ['warehouse_id' => $log->warehouse_id]) }}" class="btn btn-sm btn-icon text-primary" title="View Locations"><i class="bi bi-geo-alt"></i></a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="15" class="text-center py-4 text-muted">No location generation runs found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($logs->hasPages())
                <div class="p-3 border-top">{{ $logs->links() }}</div>
            @endif
        </div>
    </div>
@endsection
