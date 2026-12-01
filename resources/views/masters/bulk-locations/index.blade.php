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
                <form action="{{ route('masters.bulk-locations.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <select name="warehouse_id" class="form-select">
                            <option value="">All Warehouses</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (string) request('warehouse_id') === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="generation_type" class="form-select">
                            <option value="">All Generation Types</option>
                            <option value="Initial" {{ request('generation_type') === 'Initial' ? 'selected' : '' }}>Initial Generation</option>
                            <option value="Incremental" {{ request('generation_type') === 'Incremental' ? 'selected' : '' }}>Incremental Generation</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            @foreach(['Preview', 'Queued', 'Processing', 'Completed', 'Partially Failed', 'Failed'] as $st)
                                <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Gen ID</th>
                            <th>Warehouse</th>
                            <th>Configuration (Ver)</th>
                            <th>Type / Scope</th>
                            <th class="text-end">Expected</th>
                            <th class="text-end">Generated</th>
                            <th class="text-end">Failed</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($logs as $log)
                            <tr>
                                <td class="fw-bold"><a href="{{ route('masters.bulk-locations.show', $log) }}" class="text-decoration-none text-dark">{{ $log->generation_code }}</a></td>
                                <td class="small">{{ $log->warehouse?->code }} - {{ $log->warehouse?->name }}</td>
                                <td class="small">{{ $log->structure?->configuration_name }} (V{{ $log->configuration_version }})</td>
                                <td class="small">{{ $log->generation_type }} / {{ $log->generation_scope }}</td>
                                <td class="text-end">{{ number_format($log->expected_count) }}</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($log->generated_count) }}</td>
                                <td class="text-end {{ $log->failed_count > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ number_format($log->failed_count) }}</td>
                                <td><span class="badge {{ $log->status === 'Completed' ? 'bg-success-subtle text-success-emphasis' : ($log->status === 'Preview' ? 'bg-info-subtle text-info-emphasis' : 'bg-warning-subtle text-warning-emphasis') }}">{{ $log->status }}</span></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('masters.bulk-locations.show', $log) }}" class="btn btn-sm btn-outline-secondary me-1" title="Details">Details</a>
                                    <a href="{{ route('masters.bulk-locations.edit', $log) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center py-4 text-muted">No location generation runs found.</td></tr>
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
