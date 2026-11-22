@extends('layouts.app')
@section('title', 'State Master & GST State Code Configuration')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="page-title">State Master</h2>
                <p class="page-subtitle">Configure Indian States, Union Territories, and GST State Codes (master data only).</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.states.export', request()->query()) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Export
                </a>
                <a href="{{ route('masters.states.create') }}" class="btn btn-primary-sattva">
                    <i class="bi bi-plus-lg me-1"></i> Add State
                </a>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.states.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control"
                            placeholder="Search by state name or GST code...">
                    </div>
                    <div class="col-md-3">
                        <select name="state_type" class="form-select">
                            <option value="">All State Types</option>
                            @foreach($stateTypes as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" {{ request('state_type') === $typeKey ? 'selected' : '' }}>
                                    {{ $typeKey }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.states.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-responsive-cards">
                    <thead class="table-light">
                        <tr>
                            <th>State ID</th>
                            <th>
                                @php $nextNameDir = ($sortBy === 'state_name' && $sortDir === 'asc') ? 'desc' : 'asc'; @endphp
                                <a href="{{ route('masters.states.index', array_merge(request()->query(), ['sort' => 'state_name', 'direction' => $nextNameDir])) }}" class="text-decoration-none text-dark">
                                    State Name <i class="bi bi-arrow-down-up small text-muted"></i>
                                </a>
                            </th>
                            <th>
                                @php $nextCodeDir = ($sortBy === 'gst_state_code' && $sortDir === 'asc') ? 'desc' : 'asc'; @endphp
                                <a href="{{ route('masters.states.index', array_merge(request()->query(), ['sort' => 'gst_state_code', 'direction' => $nextCodeDir])) }}" class="text-decoration-none text-dark">
                                    GST State Code <i class="bi bi-arrow-down-up small text-muted"></i>
                                </a>
                            </th>
                            <th>State Type</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th width="140" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($states as $st)
                            @php
                                $deps = $dependencyCounts[$st->id] ?? ['total' => 0, 'active_registrations' => 0, 'pending_documents' => 0];
                                $nextAction = $st->status === 'Active' ? 'Deactivate' : 'Activate';
                                $depWarn = ($deps['active_registrations'] > 0 || $deps['pending_documents'] > 0 || $deps['total'] > 0)
                                    ? " Dependency warning: {$deps['active_registrations']} active registration(s), {$deps['pending_documents']} pending document(s), {$deps['total']} total link(s)."
                                    : '';
                            @endphp
                            <tr>
                                <td data-label="State ID" class="text-muted small">#{{ $st->id }}</td>
                                <td data-label="State Name" class="fw-semibold text-dark">{{ $st->state_name }}</td>
                                <td data-label="GST State Code">
                                    <span class="badge bg-light text-dark border font-monospace">{{ $st->gst_state_code }}</span>
                                </td>
                                <td data-label="State Type">
                                    <span class="badge bg-light text-secondary border">{{ $st->state_type }}</span>
                                </td>
                                <td data-label="Status">
                                    <span class="badge-status badge-status-{{ strtolower($st->status) }}">{{ $st->status }}</span>
                                </td>
                                <td data-label="Created Date" class="small text-muted">
                                    {{ optional($st->created_at)->format('d-m-Y') ?: '-' }}
                                </td>
                                <td data-label="Action" class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"
                                        onclick="openStateViewModal('{{ route('masters.states.show', $st) }}')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <a href="{{ route('masters.states.edit', $st) }}"
                                        class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="{{ route('masters.states.toggle-status', $st) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="button"
                                            class="btn btn-sm btn-icon {{ $st->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }}"
                                            title="{{ $nextAction }}"
                                            onclick="confirmAction('Do you want to {{ strtolower($nextAction) }} {{ addslashes($st->state_name) }}?{{ addslashes($depWarn) }}', this.closest('form'))">
                                            <i class="bi {{ $st->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No states found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($states->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $states->firstItem() }} to {{ $states->lastItem() }} of {{ $states->total() }}</span>
                    {{ $states->links() }}
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="viewStateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">View State Master</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewStateModalBody">
                    <div class="text-center py-4 text-muted">Loading...</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openStateViewModal(url) {
            const modalEl = document.getElementById('viewStateModal');
            const bodyEl = document.getElementById('viewStateModalBody');
            bodyEl.innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();

            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => res.json())
                .then(data => {
                    const deps = data.dependencies || {};
                    const breakdown = Object.entries(deps.breakdown || {})
                        .map(([k, v]) => `<span class="badge bg-warning-subtle text-warning-emphasis border me-1">${k}: ${v}</span>`)
                        .join('');
                    const auditRows = (data.audits || []).map(a => `
                        <tr>
                            <td><span class="badge bg-light text-dark border">${a.action_type}</span></td>
                            <td>${a.changed_by || 'System'}</td>
                            <td class="small">${a.changed_at || '-'}</td>
                            <td class="small text-muted">Code: ${(a.new_values && a.new_values.gst_state_code) || '-'} | Status: ${(a.new_values && a.new_values.status) || '-'}</td>
                        </tr>
                    `).join('');

                    bodyEl.innerHTML = `
                        <div class="row g-3 mb-3">
                            <div class="col-md-4"><small class="text-muted d-block">State ID</small><strong>#${data.id}</strong></div>
                            <div class="col-md-4"><small class="text-muted d-block">State Name</small><strong>${data.state_name || '-'}</strong></div>
                            <div class="col-md-4"><small class="text-muted d-block">GST State Code</small><span class="badge bg-light text-dark border font-monospace">${data.gst_state_code || '-'}</span></div>
                            <div class="col-md-4"><small class="text-muted d-block">State Type</small><strong>${data.state_type || '-'}</strong></div>
                            <div class="col-md-4"><small class="text-muted d-block">Status</small><span class="badge-status badge-status-${(data.status || '').toLowerCase()}">${data.status || '-'}</span></div>
                            <div class="col-md-4"><small class="text-muted d-block">Created Date</small><strong>${data.created_at || '-'}</strong></div>
                            <div class="col-12"><small class="text-muted d-block">Remarks</small><div>${data.remarks || '-'}</div></div>
                            <div class="col-12">
                                <small class="text-muted d-block">Dependency Counts</small>
                                <div class="small mb-1">Active Registrations: <strong>${deps.active_registrations || 0}</strong> | Pending Documents: <strong>${deps.pending_documents || 0}</strong> | Total Links: <strong>${deps.total || 0}</strong></div>
                                <div>${breakdown || ''}</div>
                            </div>
                        </div>
                        <h6 class="fw-bold mt-3 mb-2">Audit History</h6>
                        <div class="table-responsive" style="max-height: 220px;">
                            <table class="table table-sm mb-0">
                                <thead class="table-light"><tr><th>Action</th><th>By</th><th>At</th><th>Values</th></tr></thead>
                                <tbody>${auditRows || '<tr><td colspan="4" class="text-center text-muted py-2">No audit rows</td></tr>'}</tbody>
                            </table>
                        </div>
                    `;
                })
                .catch(() => {
                    bodyEl.innerHTML = '<div class="text-danger">Unable to load state details.</div>';
                });
        }
    </script>
@endsection
