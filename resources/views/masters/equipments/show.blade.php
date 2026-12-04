@extends('layouts.app')
@section('title', 'Equipment Details — ' . $equipment->code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $equipment->name }} <span class="text-muted fs-5">({{ $equipment->code }})</span></h2>
                <p class="page-subtitle mb-0">Equipment capacity, facility assignment, and calibration status.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.equipments.edit', $equipment) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-pencil me-1"></i> Edit
                </a>
                <a href="{{ route('masters.equipments.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back
                </a>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <div class="row g-3 small">
                    <div class="col-md-4"><span class="text-muted d-block">Equipment Code</span><strong>{{ $equipment->code }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Equipment Name</span><strong>{{ $equipment->name }}</strong></div>
                    <div class="col-md-4"><span class="text-muted d-block">Status</span><x-status-badge :status="$equipment->status" /></div>
                    <div class="col-md-4"><span class="text-muted d-block">Equipment Type</span><span>{{ $equipment->equipment_type ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Plant Facility</span><span>{{ $equipment->plant?->name ?? '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Equipment Status</span><span>{{ $equipment->equipment_status ?: '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Capacity</span><span>{{ $equipment->capacity ? $equipment->capacity . ' ' . ($equipment->capacity_uom ?: ($equipment->capacityUom?->uom_code ?? '')) : '-' }}</span></div>
                    <div class="col-md-4"><span class="text-muted d-block">Calibration Due</span><span>{{ ($equipment->calibration_due_date ?? $equipment->next_calibration_date) ? \Carbon\Carbon::parse($equipment->calibration_due_date ?? $equipment->next_calibration_date)->format('d-m-Y') : '-' }}</span></div>
                    @if($equipment->remarks)
                        <div class="col-12"><span class="text-muted d-block">Remarks</span><div>{{ $equipment->remarks }}</div></div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
