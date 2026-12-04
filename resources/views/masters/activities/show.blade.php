@extends('layouts.app')
@section('title', 'Activity Details — ' . $activity->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $activity->name }} <span class="text-muted fs-5">({{ $activity->code }})</span></h2>
                <p class="page-subtitle mb-0">Processing activity configuration and timing rules.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.activities.edit', $activity) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.activities.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Activity Code</span><strong>{{ $activity->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Activity Name</span><strong>{{ $activity->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$activity->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Activity Type</span><span>{{ $activity->activity_type ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Default Duration</span><span>{{ $activity->default_duration ? $activity->default_duration . ' ' . $activity->duration_uom : '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Operator Entry Required</span><span>{{ $activity->operator_entry_required ? 'Yes' : 'No' }}</span></div>
                    <div class="col-12"><span class="text-muted d-block">Description</span><div>{{ $activity->description ?: '-' }}</div></div>
                    @if($activity->instructions)
                        <div class="col-12"><span class="text-muted d-block">Instructions</span><div>{{ $activity->instructions }}</div></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
