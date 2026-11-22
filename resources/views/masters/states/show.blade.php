@extends('layouts.app')
@section('title', 'State Details: ' . $state->state_name)
@section('content')
    <div class="container-fluid px-0" style="max-width: 820px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">{{ $state->gst_state_code }} - {{ $state->state_name }}</h2>
                <p class="page-subtitle">State ID #{{ $state->id }} | {{ $state->state_type_label }}</p>
            </div>
            <a href="{{ route('masters.states.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-4">
                <div class="row g-3">
                    <div class="col-md-4"><small class="text-muted d-block">State ID</small><strong>#{{ $state->id }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">State Name</small><strong>{{ $state->state_name }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">GST State Code</small><span class="badge bg-light text-dark border font-monospace">{{ $state->gst_state_code }}</span></div>
                    <div class="col-md-4"><small class="text-muted d-block">State Type</small><strong>{{ $state->state_type }}</strong></div>
                    <div class="col-md-4"><small class="text-muted d-block">Status</small><span class="badge-status badge-status-{{ strtolower($state->status) }}">{{ $state->status }}</span></div>
                    <div class="col-md-4"><small class="text-muted d-block">Created Date</small><strong>{{ optional($state->created_at)->format('d-m-Y') }}</strong></div>
                    <div class="col-12"><small class="text-muted d-block">Remarks</small><div>{{ $state->remarks ?: '-' }}</div></div>
                    <div class="col-12">
                        <small class="text-muted d-block">Dependency Counts</small>
                        <div class="small">
                            Total Links: <strong>{{ $dependencies['total'] ?? 0 }}</strong> |
                            Active GST Registrations: <strong>{{ $dependencies['active_registrations'] ?? 0 }}</strong> |
                            Open/Pending Documents: <strong>{{ $dependencies['pending_documents'] ?? 0 }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="card-header bg-white py-3 fw-bold">Audit History</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Action</th>
                            <th>Changed By</th>
                            <th>Changed At</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($state->audits as $audit)
                            <tr>
                                <td><span class="badge bg-light text-dark border">{{ $audit->action_type }}</span></td>
                                <td>{{ $audit->changedByUser?->name ?? 'System' }}</td>
                                <td class="small">{{ optional($audit->changed_at)->format('d-m-Y H:i') }}</td>
                                <td class="small text-muted">
                                    Code: {{ $audit->new_values['gst_state_code'] ?? '-' }} | Status: {{ $audit->new_values['status'] ?? '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-3">No audit entries.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
