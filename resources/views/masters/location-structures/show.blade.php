@extends('layouts.app')
@section('title', 'Location Structure Preview — ' . $locationStructure->configuration_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $locationStructure->configuration_name }} <span class="text-muted fs-5">(V{{ $locationStructure->version_number }})</span></h2>
                <p class="page-subtitle mb-0">Warehouse: <strong>{{ $locationStructure->warehouse?->code }} - {{ $locationStructure->warehouse?->name }}</strong> | Status: <strong>{{ $locationStructure->status }}</strong></p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @if($locationStructure->isDraft())
                    <a href="{{ route('masters.location-structures.edit', $locationStructure) }}" class="btn btn-outline-primary">
                        <i class="bi bi-pencil me-1"></i> Edit Draft
                    </a>
                    <form action="{{ route('masters.location-structures.confirm', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-success">Confirm Structure</button>
                    </form>
                    <form action="{{ route('masters.location-structures.activate', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-primary-sattva">Activate Structure</button>
                    </form>
                @elseif($locationStructure->status === 'Confirmed')
                    <form action="{{ route('masters.location-structures.activate', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-primary-sattva">Activate Structure</button>
                    </form>
                    <form action="{{ route('masters.location-structures.new-version', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">Create New Version</button>
                    </form>
                @elseif($locationStructure->status === 'Active')
                    <form action="{{ route('masters.location-structures.new-version', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">Create New Version</button>
                    </form>
                    <form action="{{ route('masters.location-structures.deactivate', $locationStructure) }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning">Deactivate</button>
                    </form>
                @endif
                <a href="{{ route('masters.location-structures.index') }}" class="btn btn-outline-secondary">Back</a>
            </div>
        </div>

        @if($preview['large_scale_warning'])
            <div class="alert alert-warning">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                Expected location count is <strong>{{ number_format($preview['expected_total']) }}</strong>. Preview shows representative first/last codes per level without loading all nodes into browser memory.
            </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-md-3"><div class="card card-sattva p-3"><div class="text-muted small">Hierarchy Levels</div><div class="fs-4 fw-bold">{{ $locationStructure->total_levels }}</div></div></div>
            <div class="col-md-3"><div class="card card-sattva p-3"><div class="text-muted small">Expected Total Locations</div><div class="fs-4 fw-bold text-success">{{ number_format($preview['expected_total']) }}</div></div></div>
            <div class="col-md-3"><div class="card card-sattva p-3"><div class="text-muted small">Generated Locations</div><div class="fs-4 fw-bold">{{ number_format($generatedCount) }}</div></div></div>
            <div class="col-md-3"><div class="card card-sattva p-3"><div class="text-muted small">Configuration Status</div><div class="fs-5 fw-bold mt-1">{{ $locationStructure->status }}</div></div></div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Dynamic Hierarchy & Sample Code Preview</h6></div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Seq</th>
                            <th>Location Type</th>
                            <th>Parent Level</th>
                            <th class="text-end">Children / Parent</th>
                            <th class="text-end">Expected Locations</th>
                            <th>Inventory Storage</th>
                            <th>Sample First Code</th>
                            <th>Sample Last Code</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($preview['levels'] as $lvl)
                            <tr>
                                <td class="fw-bold">{{ $lvl['sequence'] }}</td>
                                <td>{{ $lvl['location_type'] }} <small class="text-muted">({{ $lvl['location_type_code'] }})</small></td>
                                <td>{{ $lvl['parent_type'] }}</td>
                                <td class="text-end">{{ number_format($lvl['children_per_parent']) }}</td>
                                <td class="text-end fw-semibold text-success">{{ number_format($lvl['expected_count']) }}</td>
                                <td><span class="badge {{ $lvl['allow_inventory_storage'] ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted' }}">{{ $lvl['allow_inventory_storage'] ? 'Yes' : 'No' }}</span></td>
                                <td><code>{{ $lvl['sample_first_code'] }}</code></td>
                                <td><code>{{ $lvl['sample_last_code'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Version History for {{ $locationStructure->warehouse?->name }}</h6></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Code</th><th>Version</th><th>Expected Locations</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($versions as $v)
                            <tr class="{{ $v->id === $locationStructure->id ? 'table-success' : '' }}">
                                <td class="fw-semibold">{{ $v->configuration_code }}</td>
                                <td>V{{ $v->version_number }}</td>
                                <td>{{ number_format($v->expected_location_count) }}</td>
                                <td>{{ $v->status }}</td>
                                <td class="small">{{ $v->created_at?->format('d-m-Y H:i') }}</td>
                                <td><a href="{{ route('masters.location-structures.show', $v) }}" class="btn btn-sm btn-outline-secondary">Open</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
