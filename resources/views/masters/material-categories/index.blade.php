@extends('layouts.app')
@section('title', 'Material Category Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h2 class="page-title">Material Category Master</h2>
                <p class="page-subtitle">Configure material hierarchy, default UOM, and module applicability flags.</p>
            </div>
            <a href="{{ route('masters.material-categories.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add Material Category
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.material-categories.index') }}" method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-1">Search</label>
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                            placeholder="Search name or code...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small text-muted mb-1">Parent Category</label>
                        <select name="parent_id" class="form-select form-select-sm">
                            <option value="">All Parents</option>
                            @foreach($parentOptions as $opt)
                                <option value="{{ $opt->id }}" {{ (string) request('parent_id') === (string) $opt->id ? 'selected' : '' }}>
                                    {{ $opt->full_path }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small text-muted mb-1">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    @foreach($flagFields as $flagCol => $flagLabel)
                        <div class="col-md-2 col-6">
                            <label class="form-label small text-muted mb-1">{{ str_replace(' Applicable', '', $flagLabel) }}</label>
                            <select name="{{ $flagCol }}" class="form-select form-select-sm">
                                <option value="">All</option>
                                <option value="1" {{ request($flagCol) === '1' ? 'selected' : '' }}>Yes</option>
                                <option value="0" {{ request($flagCol) === '0' ? 'selected' : '' }}>No</option>
                            </select>
                        </div>
                    @endforeach
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter btn-sm flex-grow-1">Filter</button>
                        <a href="{{ route('masters.material-categories.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 table-responsive-cards">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Code</th>
                            <th>Parent Category</th>
                            <th>Default UOM</th>
                            <th>Purchase</th>
                            <th>Consume</th>
                            <th>Output</th>
                            <th>Inventory</th>
                            <th>Sales</th>
                            <th>QC</th>
                            <th>Status</th>
                            <th width="160" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($categories as $cat)
                            @php $isUsed = isset($usedIds[$cat->id]); @endphp
                            <tr>
                                <td data-label="Name" class="fw-semibold text-dark">{{ $cat->name }}</td>
                                <td data-label="Code"><span class="badge bg-light text-dark border">{{ $cat->code }}</span></td>
                                <td data-label="Parent Category" class="small text-muted">{{ $cat->parent ? $cat->parent->full_path : '-' }}</td>
                                <td data-label="Default UOM" class="small">{{ $cat->defaultUom ? $cat->defaultUom->display_label : '-' }}</td>
                                @foreach(['purchase_applicable' => 'Purchase', 'production_consumption_applicable' => 'Consume', 'production_output_applicable' => 'Output', 'inventory_applicable' => 'Inventory', 'sales_applicable' => 'Sales', 'qc_applicable' => 'QC'] as $fCol => $fTitle)
                                    <td data-label="{{ $fTitle }}">
                                        @if($cat->{$fCol})
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">Yes</span>
                                        @else
                                            <span class="badge bg-light text-muted border">No</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td data-label="Status">
                                    <span class="badge-status badge-status-{{ strtolower($cat->status) }}">{{ $cat->status }}</span>
                                </td>
                                <td data-label="Action" class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"
                                        onclick="openMaterialCategoryViewModal('{{ route('masters.material-categories.show', $cat) }}')">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                    <a href="{{ route('masters.material-categories.edit', $cat) }}"
                                        class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form action="{{ route('masters.material-categories.toggle-status', $cat) }}" method="POST" class="d-inline">
                                        @csrf
                                        @php $nextAction = $cat->status === 'Active' ? 'deactivate' : 'activate'; @endphp
                                        <button type="button"
                                            class="btn btn-sm btn-icon {{ $cat->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }} me-1"
                                            title="{{ ucfirst($nextAction) }}"
                                            onclick="confirmAction('Do you want to {{ $nextAction }} category {{ addslashes($cat->name) }}?', this.closest('form'))">
                                            <i class="bi {{ $cat->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                        </button>
                                    </form>
                                    @if(!$isUsed)
                                        <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                            data-url="{{ route('masters.material-categories.destroy', $cat) }}"
                                            data-name="{{ $cat->name }}" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="12" class="text-center py-4 text-muted">No Material Categories found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($categories->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $categories->firstItem() }} to {{ $categories->lastItem() }} of {{ $categories->total() }}</span>
                    {{ $categories->links() }}
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="viewMaterialCategoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">View Material Category</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="viewMaterialCategoryModalBody">
                    <div class="text-center py-4 text-muted">Loading...</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openMaterialCategoryViewModal(url) {
            const modalEl = document.getElementById('viewMaterialCategoryModal');
            const bodyEl = document.getElementById('viewMaterialCategoryModalBody');
            bodyEl.innerHTML = '<div class="text-center py-4 text-muted">Loading...</div>';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();

            const badge = (val) => val
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle">Yes</span>'
                : '<span class="badge bg-light text-muted border">No</span>';

            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(res => res.json())
                .then(data => {
                    const usageItems = Object.entries(data.usage_breakdown || {})
                        .map(([k, v]) => `<span class="badge bg-warning-subtle text-warning-emphasis border me-1">${k}: ${v}</span>`)
                        .join('');
                    bodyEl.innerHTML = `
                        <div class="row g-3 mb-3">
                            <div class="col-md-6"><small class="text-muted d-block">Category Name</small><strong>${data.name || '-'}</strong></div>
                            <div class="col-md-6"><small class="text-muted d-block">Category Code</small><span class="badge bg-light text-dark border">${data.code || '-'}</span></div>
                            <div class="col-md-6"><small class="text-muted d-block">Full Hierarchy Path</small><strong>${data.full_path || '-'}</strong></div>
                            <div class="col-md-6"><small class="text-muted d-block">Default UOM</small><strong>${data.default_uom || '-'}</strong></div>
                            <div class="col-md-6"><small class="text-muted d-block">Status</small><span class="badge-status badge-status-${(data.status || '').toLowerCase()}">${data.status || '-'}</span></div>
                            <div class="col-12"><small class="text-muted d-block">Description</small><div>${data.description || '-'}</div></div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">Purchase Applicable</span>${badge(data.purchase_applicable)}</div></div>
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">Production Consumption</span>${badge(data.production_consumption_applicable)}</div></div>
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">Production Output</span>${badge(data.production_output_applicable)}</div></div>
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">Inventory Applicable</span>${badge(data.inventory_applicable)}</div></div>
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">Sales Applicable</span>${badge(data.sales_applicable)}</div></div>
                            <div class="col-md-4"><div class="border rounded p-2 d-flex justify-content-between"><span class="small">QC Applicable</span>${badge(data.qc_applicable)}</div></div>
                        </div>
                        <div><small class="text-muted d-block">Usage Status</small>${usageItems || '<span class="text-muted small">Not referenced by any record</span>'}</div>
                    `;
                })
                .catch(() => {
                    bodyEl.innerHTML = '<div class="text-danger">Unable to load category details.</div>';
                });
        }
    </script>
@endsection
