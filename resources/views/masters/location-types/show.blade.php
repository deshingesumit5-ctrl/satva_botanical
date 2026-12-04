@extends('layouts.app')
@section('title', 'Location Type Details — ' . $locationType->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $locationType->name }} <span class="text-muted fs-5">({{ $locationType->code }})</span></h2>
                <p class="page-subtitle mb-0">Storage level properties, permitted parent-child hierarchy, and numbering defaults.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.location-types.edit', $locationType) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.location-types.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Location Type Profile</h6></div>
                    <div class="card-sattva-body">
                        <div class="row g-2 small">
                            <div class="col-5 text-muted">Location Type ID</div><div class="col-7 fw-semibold">#{{ $locationType->id }}</div>
                            <div class="col-5 text-muted">Code</div><div class="col-7 fw-semibold">{{ $locationType->code }}</div>
                            <div class="col-5 text-muted">Name</div><div class="col-7 fw-semibold">{{ $locationType->name }}</div>
                            <div class="col-5 text-muted">Description</div><div class="col-7">{{ $locationType->description ?: '-' }}</div>
                            <div class="col-5 text-muted">Parent Level</div><div class="col-7">{{ $locationType->parentType ? $locationType->parentType->name . ' (' . $locationType->parentType->code . ')' : 'Warehouse (Root Level 0)' }}</div>
                            <div class="col-5 text-muted">Hierarchy Sequence</div><div class="col-7">{{ $locationType->hierarchy_sequence }}</div>
                            <div class="col-5 text-muted">Can Have Children</div><div class="col-7">{{ $locationType->can_have_children ? 'Yes' : 'No (Terminal Node)' }}</div>
                            <div class="col-5 text-muted">Allow Multiple Children</div><div class="col-7">{{ $locationType->allow_multiple_children ? 'Yes' : 'No' }}</div>
                            <div class="col-5 text-muted">Allow Inventory Storage</div><div class="col-7">{{ $locationType->allow_inventory_storage ? 'Yes' : 'No' }}</div>
                            <div class="col-5 text-muted">Status</div><div class="col-7"><x-status-badge :status="$locationType->status" /></div>
                            <div class="col-5 text-muted">Remarks</div><div class="col-7">{{ $locationType->remarks ?: '-' }}</div>
                            <div class="col-5 text-muted">Created By</div><div class="col-7">{{ $locationType->createdByUser?->name ?? 'System' }}</div>
                            <div class="col-5 text-muted">Created Date</div><div class="col-7">{{ $locationType->created_at?->format('d-m-Y H:i') ?? '-' }}</div>
                            <div class="col-5 text-muted">Updated By</div><div class="col-7">{{ $locationType->updatedByUser?->name ?? '-' }}</div>
                            <div class="col-5 text-muted">Updated Date</div><div class="col-7">{{ $locationType->updated_at?->format('d-m-Y H:i') ?? '-' }}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card card-sattva h-100">
                    <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Numbering Defaults & Child Levels</h6></div>
                    <div class="card-sattva-body small">
                        <div class="mb-3">
                            <div><strong>Sample Generated Code:</strong> <code>{{ $locationType->formatSequenceNumber(1) }}</code></div>
                            <div><strong>Format:</strong> {{ \App\Models\LocationType::NUMBERING_FORMATS[$locationType->default_numbering_format] ?? $locationType->default_numbering_format }}</div>
                            <div><strong>Prefix / Digits / Separator:</strong> {{ $locationType->default_numbering_prefix ?: '-' }} / {{ $locationType->default_digits }} / <code>{{ $locationType->default_separator }}</code></div>
                        </div>
                        @if(!empty($dependencies))
                            <div class="alert alert-warning py-2 px-3 small mb-3">
                                <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1"></i> Active Dependencies</div>
                                <ul class="mb-0 ps-3">
                                    @foreach($dependencies as $dep)
                                        <li>{{ $dep }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        <hr>
                        <div class="fw-semibold mb-1">Configured Child Location Types:</div>
                        @if($locationType->childTypes->isNotEmpty())
                            <ul class="mb-0 ps-3">
                                @foreach($locationType->childTypes as $ct)
                                    <li>{{ $ct->name }} ({{ $ct->code }}) — <x-status-badge :status="$ct->status" /></li>
                                @endforeach
                            </ul>
                        @else
                            <div class="text-muted">No child types configured under this level.</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
