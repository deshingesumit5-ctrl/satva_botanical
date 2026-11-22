@extends('layouts.app')
@section('title', 'Unit of Measurement (UOM) Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="page-title">Unit of Measurement (UOM)</h2>
                <p class="page-subtitle">Configure standard units, codes, classification types, and decimal precision.</p>
            </div>
            <a href="{{ route('masters.uoms.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add New UOM
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.uoms.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control"
                            placeholder="Search by UOM name or code...">
                    </div>
                    <div class="col-md-3">
                        <select name="uom_type" class="form-select">
                            <option value="">All UOM Types</option>
                            @foreach($uomTypes as $type)
                                <option value="{{ $type }}" {{ request('uom_type') === $type ? 'selected' : '' }}>{{ $type }}</option>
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
                        <a href="{{ route('masters.uoms.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-responsive-cards">
                    <thead class="table-light">
                        <tr>
                            <th>UOM Name</th>
                            <th>UOM Code</th>
                            <th>UOM Type</th>
                            <th>Decimal Precision</th>
                            <th>Description</th>
                            <th>Status</th>
                            <th width="160" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($uoms as $uom)
                            @php $isUsed = isset($usedIds[$uom->id]); @endphp
                            <tr>
                                <td data-label="UOM Name" class="fw-semibold text-dark">{{ $uom->uom_name }}</td>
                                <td data-label="UOM Code">
                                    <span class="badge bg-light text-dark border">{{ $uom->uom_code }}</span>
                                </td>
                                <td data-label="UOM Type">
                                    <span class="text-dark">{{ $uom->resolved_uom_type }}</span>
                                    @if(!$uom->is_stock_unit)
                                        <small class="d-block text-muted">Process Unit</small>
                                    @endif
                                </td>
                                <td data-label="Decimal Precision">
                                    {{ $precisionOptions[(int) ($uom->decimal_precision ?? 2)] ?? $uom->decimal_precision }}
                                </td>
                                <td data-label="Description" class="text-muted small">
                                    {{ \Illuminate\Support\Str::limit($uom->description ?: '-', 50) }}
                                </td>
                                <td data-label="Status">
                                    <span class="badge-status badge-status-{{ strtolower($uom->status) }}">{{ $uom->status }}</span>
                                </td>
                                <td data-label="Action" class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary me-1"
                                        title="View" onclick="openUomViewModal('{{ route('masters.uoms.show', $uom) }}')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <a href="{{ route('masters.uoms.edit', $uom) }}"
                                        class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="{{ route('masters.uoms.toggle-status', $uom) }}" method="POST" class="d-inline">
                                        @csrf
                                        @php $nextAction = $uom->status === 'Active' ? 'deactivate' : 'activate'; @endphp
                                        <button type="button"
                                            class="btn btn-sm btn-icon {{ $uom->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }} me-1"
                                            title="{{ ucfirst($nextAction) }}"
                                            onclick="confirmAction('Do you want to {{ $nextAction }} UOM {{ addslashes($uom->uom_name) }}?', this.closest('form'))">
                                            <i class="bi {{ $uom->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                        </button>
                                    </form>
                                    @if(!$isUsed)
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                            data-url="{{ route('masters.uoms.destroy', $uom) }}"
                                            data-name="{{ $uom->uom_name }}" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No UOM records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($uoms->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $uoms->firstItem() }} to {{ $uoms->lastItem() }} of
                        {{ $uoms->total() }}</span>
                    {{ $uoms->links() }}
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="viewUomModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">View UOM</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewUomModalBody">
                    <div class="text-center py-4 text-muted">Loading...</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openUomViewModal(url) {
            const modalEl = document.getElementById('viewUomModal');
            const bodyEl = document.getElementById('viewUomModalBody');
            bodyEl.innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => res.json())
                .then(data => {
                    const usageItems = Object.entries(data.usage_breakdown || {})
                        .map(([k, v]) => `<span class="badge bg-warning-subtle text-warning-emphasis border me-1">${k}: ${v}</span>`)
                        .join('');
                    bodyEl.innerHTML = `
                        <div class="row g-3">
                            <div class="col-6"><small class="text-muted d-block">UOM Name</small><strong>${data.uom_name || '-'}</strong></div>
                            <div class="col-6"><small class="text-muted d-block">UOM Code</small><span class="badge bg-light text-dark border">${data.uom_code || '-'}</span></div>
                            <div class="col-6"><small class="text-muted d-block">UOM Type</small><strong>${data.uom_type || '-'}</strong></div>
                            <div class="col-6"><small class="text-muted d-block">Decimal Precision</small><strong>${data.precision_label ?? data.decimal_precision}</strong></div>
                            <div class="col-6"><small class="text-muted d-block">Eligibility</small><strong>${data.eligibility_label || '-'}</strong></div>
                            <div class="col-6"><small class="text-muted d-block">Status</small><span class="badge-status badge-status-${(data.status || '').toLowerCase()}">${data.status || '-'}</span></div>
                            <div class="col-12"><small class="text-muted d-block">Description</small><div>${data.description || '-'}</div></div>
                            <div class="col-12"><small class="text-muted d-block">Usage Status</small><div>${usageItems || '<span class="text-muted small">Not referenced by any record</span>'}</div></div>
                        </div>
                    `;
                })
                .catch(() => {
                    bodyEl.innerHTML = '<div class="text-danger">Unable to load UOM details.</div>';
                });
        }
    </script>
@endsection
