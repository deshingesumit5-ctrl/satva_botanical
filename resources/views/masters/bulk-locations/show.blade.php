@extends('layouts.app')
@section('title', 'Generation Details — ' . $log->generation_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $log->generation_code }} — {{ $log->warehouse?->name }}</h2>
                <p class="page-subtitle mb-0">Structure: {{ $log->structure?->configuration_name }} (V{{ $log->configuration_version }}) | Type: {{ $log->generation_type }} / {{ $log->generation_scope }}</p>
            </div>
            <div class="d-flex gap-2">
                @if(in_array($log->status, ['Draft', 'Preview']))
                    <form action="{{ route('masters.bulk-locations.start', $log) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-primary-sattva">
                            <i class="bi bi-play-fill me-1"></i> Start Location Generation
                        </button>
                    </form>
                @endif
                @if($log->failed_count > 0)
                    <form action="{{ route('masters.bulk-locations.retry', $log) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-warning">
                            <i class="bi bi-arrow-repeat me-1"></i> Retry Failed Records
                        </button>
                    </form>
                @endif
                <a href="{{ route('masters.locations.index', ['warehouse_id' => $log->warehouse_id]) }}" class="btn btn-outline-success">
                    <i class="bi bi-geo-alt me-1"></i> View Warehouse Locations
                </a>
                <a href="{{ route('masters.bulk-locations.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        <div class="card card-sattva mb-4 p-4">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div><strong>Status:</strong> <span class="badge bg-success-subtle text-success-emphasis" id="genStatusBadge">{{ $log->status }}</span></div>
                <div class="small text-muted">
                    Expected: <strong id="genExpected">{{ number_format($log->expected_count) }}</strong> |
                    Generated: <strong class="text-success" id="genCount">{{ number_format($log->generated_count) }}</strong> |
                    Failed: <strong class="text-danger" id="genFailed">{{ number_format($log->failed_count) }}</strong>
                </div>
            </div>
            <div class="progress" style="height: 20px;">
                <div class="progress-bar bg-success" id="genProgressBar" role="progressbar" style="width: {{ $log->progress_percent }}%;">
                    {{ $log->progress_percent }}%
                </div>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Level-Wise Progress & Preview Summary</h6></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Location Type</th><th>Parent</th><th class="text-end">Children / Parent</th><th class="text-end">Expected</th><th class="text-end">Existing Before</th><th class="text-end">Generated</th><th class="text-end">Failed</th></tr>
                    </thead>
                    <tbody>
                        @foreach($log->level_progress_json ?? [] as $lp)
                            <tr>
                                <td class="fw-semibold">{{ $lp['location_type_name'] ?? '-' }}</td>
                                <td>{{ $lp['parent_name'] ?? 'Warehouse' }}</td>
                                <td class="text-end">{{ number_format($lp['children_per_parent'] ?? 0) }}</td>
                                <td class="text-end">{{ number_format($lp['expected'] ?? 0) }}</td>
                                <td class="text-end">{{ number_format($lp['existing'] ?? 0) }}</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($lp['generated'] ?? 0) }}</td>
                                <td class="text-end text-danger">{{ number_format($lp['failed'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($log->errors->isNotEmpty())
            <div class="card card-sattva">
                <div class="card-sattva-header"><h6 class="mb-0 fw-bold text-danger">Generation Errors ({{ $log->errors->count() }})</h6></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th>Expected Code</th><th>Type</th><th>Error</th><th>Resolved</th><th>Time</th></tr></thead>
                        <tbody>
                            @foreach($log->errors as $err)
                                <tr>
                                    <td><code>{{ $err->expected_location_code }}</code></td>
                                    <td>{{ $err->locationType?->name ?? '-' }}</td>
                                    <td class="small text-danger">{{ $err->error_message }}</td>
                                    <td><span class="badge {{ $err->resolved ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">{{ $err->resolved ? 'Resolved' : 'Pending' }}</span></td>
                                    <td class="small">{{ $err->failed_at?->format('d-m-Y H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
