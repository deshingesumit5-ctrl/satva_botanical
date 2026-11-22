@extends('layouts.app')
@section('title', 'Storage Location Management')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">Storage Location Management</h2>
                <p class="page-subtitle">Manage physical warehouse hierarchy, lazy tree view, paginated list view, occupancy, and audit trail.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.locations.export-csv', request()->query()) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-download me-1"></i> Export CSV
                </a>
                <a href="{{ route('masters.locations.create', ['warehouse_id' => $selectedWarehouseId]) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-plus-lg me-1"></i> Add Manual Location
                </a>
            </div>
        </div>

        {{-- Dynamic Dashboard Summary Cards (grouped dynamically by configured LocationType) --}}
        <div class="row g-2 mb-3">
            <div class="col-md-2 col-6"><div class="card card-sattva p-3"><div class="text-muted small">Total Locations</div><div class="fs-5 fw-bold">{{ number_format($totalLocations) }}</div></div></div>
            <div class="col-md-2 col-6"><div class="card card-sattva p-3"><div class="text-muted small">Active</div><div class="fs-5 fw-bold text-success">{{ number_format($activeLocations) }}</div></div></div>
            <div class="col-md-2 col-6"><div class="card card-sattva p-3"><div class="text-muted small">Inactive</div><div class="fs-5 fw-bold text-secondary">{{ number_format($inactiveLocations) }}</div></div></div>
            <div class="col-md-3 col-6"><div class="card card-sattva p-3"><div class="text-muted small">Occupied Locations</div><div class="fs-5 fw-bold text-primary">{{ number_format($occupiedCount) }}</div></div></div>
            <div class="col-md-3 col-6"><div class="card card-sattva p-3"><div class="text-muted small">Empty Eligible</div><div class="fs-5 fw-bold">{{ number_format($emptyEligibleCount) }}</div></div></div>
        </div>

        @if($typeBreakdown->isNotEmpty())
            <div class="d-flex flex-wrap gap-2 mb-4">
                @foreach($typeBreakdown as $tb)
                    <a href="{{ route('masters.locations.index', array_merge(request()->query(), ['location_type_id' => $tb->id])) }}"
                       class="badge bg-success-subtle text-success-emphasis border border-success-subtle px-3 py-2 text-decoration-none">
                        {{ $tb->name }}: <strong>{{ number_format($tb->total) }}</strong>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.locations.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-2">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code, name, path...">
                    </div>
                    <div class="col-md-2">
                        <select name="warehouse_id" class="form-select">
                            <option value="">All Warehouses</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" {{ (string) request('warehouse_id') === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="location_type_id" class="form-select">
                            <option value="">All Location Types</option>
                            @foreach($locationTypes as $lt)
                                <option value="{{ $lt->id }}" {{ (string) request('location_type_id') === (string) $lt->id ? 'selected' : '' }}>{{ $lt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="text" name="parent_code" value="{{ request('parent_code') }}" class="form-control" placeholder="Parent Code...">
                    </div>
                    <div class="col-md-2">
                        <select name="inventory_status" class="form-select">
                            <option value="">All Occupancy</option>
                            <option value="Occupied" {{ request('inventory_status') === 'Occupied' ? 'selected' : '' }}>Occupied</option>
                            <option value="Empty" {{ request('inventory_status') === 'Empty' ? 'selected' : '' }}>Empty</option>
                            <option value="Not Applicable" {{ request('inventory_status') === 'Not Applicable' ? 'selected' : '' }}>Non-Storage</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <select name="status" class="form-select">
                            <option value="">Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                        <button type="submit" class="btn btn-dark-filter">Filter</button>
                    </div>
                </form>
            </div>
        </div>

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabListView" type="button">
                    <i class="bi bi-table me-1"></i> List View ({{ number_format($locations->total()) }})
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="treeViewTabBtn" data-bs-toggle="tab" data-bs-target="#tabTreeView" type="button">
                    <i class="bi bi-diagram-3 me-1"></i> Lazy Tree View
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="tabListView">
                <form action="{{ route('masters.locations.bulk-action') }}" method="POST" id="bulkLocationActionForm">
                    @csrf
                    <div class="card card-sattva">
                        <div class="p-2 px-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div class="small text-muted">Select rows for bulk activate / deactivate (dependency validated per record):</div>
                            <div class="d-flex gap-2 align-items-center">
                                <input type="text" name="deactivation_reason" class="form-control form-control-sm" placeholder="Reason (required for deactivate)" style="width: 220px;">
                                <button type="submit" name="action" value="activate" class="btn btn-sm btn-outline-success">Bulk Activate</button>
                                <button type="submit" name="action" value="deactivate" class="btn btn-sm btn-outline-warning">Bulk Deactivate</button>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th width="30"><input type="checkbox" class="form-check-input" id="locSelectAll"></th>
                                        <th>Location Code</th>
                                        <th>Name</th>
                                        <th>Warehouse</th>
                                        <th>Type</th>
                                        <th>Parent</th>
                                        <th class="text-center">Children</th>
                                        <th>Occupancy</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($locations as $loc)
                                        @php
                                            $qty = (float) ($stockByLoc[$loc->id] ?? 0);
                                            $occLabel = !$loc->is_inventory_storage ? 'Not Applicable' : ($qty > 0 ? 'Occupied (' . $qty . ')' : 'Empty');
                                        @endphp
                                        <tr>
                                            <td><input type="checkbox" class="form-check-input loc-row-check" name="location_ids[]" value="{{ $loc->id }}"></td>
                                            <td class="fw-bold"><a href="{{ route('masters.locations.show', $loc) }}" class="text-decoration-none text-dark">{{ $loc->location_code }}</a></td>
                                            <td>{{ $loc->name }}</td>
                                            <td class="small">{{ $loc->warehouse?->name ?? '-' }}</td>
                                            <td><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $loc->locationType?->name ?? 'General' }}</span></td>
                                            <td class="small text-muted">{{ $loc->parent?->location_code ?? 'Root' }}</td>
                                            <td class="text-center">{{ $loc->children_count }}</td>
                                            <td class="small">
                                                @if(!$loc->is_inventory_storage)
                                                    <span class="text-muted">Not Applicable</span>
                                                @elseif($qty > 0)
                                                    <span class="badge bg-primary-subtle text-primary-emphasis">{{ $occLabel }}</span>
                                                @else
                                                    <span class="badge bg-light text-muted">Empty</span>
                                                @endif
                                            </td>
                                            <td><x-status-badge :status="$loc->status" /></td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('masters.locations.show', $loc) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="Details"><i class="bi bi-eye"></i></a>
                                                <a href="{{ route('masters.locations.edit', $loc) }}" class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit"><i class="bi bi-pencil"></i></a>
                                                <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.locations.destroy', $loc) }}" data-name="{{ $loc->location_code }}" title="Delete"><i class="bi bi-trash"></i></button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="10" class="text-center py-4 text-muted">No storage locations found matching your filters.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($locations->hasPages())
                            <div class="p-3 border-top">{{ $locations->links() }}</div>
                        @endif
                    </div>
                </form>
            </div>

            <div class="tab-pane fade" id="tabTreeView">
                <div class="card card-sattva p-3">
                    <div class="row g-2 align-items-center mb-3">
                        <div class="col-md-5">
                            <select id="treeWarehouseSelect" class="form-select">
                                <option value="">Select Warehouse to Browse Tree</option>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w->id }}" {{ (string) $selectedWarehouseId === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7 text-muted small">
                            Root locations load first; child levels load lazily on expand (max 100 per chunk) for high performance.
                        </div>
                    </div>
                    <div id="locationTreeContainer" class="border rounded p-3 bg-light small">
                        Select a warehouse to load root storage nodes.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const selectAll = document.getElementById('locSelectAll');
        if (selectAll) {
            selectAll.addEventListener('change', function() {
                document.querySelectorAll('.loc-row-check').forEach(cb => { cb.checked = selectAll.checked; });
            });
        }

        const treeWhSel = document.getElementById('treeWarehouseSelect');
        const treeContainer = document.getElementById('locationTreeContainer');

        async function fetchTreeChunk(warehouseId, parentId, page, targetContainer) {
            const params = new URLSearchParams({ warehouse_id: warehouseId, page: String(page) });
            if (parentId) params.set('parent_id', String(parentId));
            const res = await fetch(`{{ route('masters.locations.tree-nodes') }}?${params.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (page === 1) targetContainer.innerHTML = '';

            if (!data.nodes || data.nodes.length === 0) {
                if (page === 1) targetContainer.innerHTML = '<div class="text-muted py-2">No locations under this node.</div>';
                return;
            }

            data.nodes.forEach(node => {
                const wrap = document.createElement('div');
                wrap.className = 'mb-1 ps-2 border-start';
                const hasKids = node.children_count > 0;
                const occBadge = !node.is_inventory_storage ? '' : (node.occupied
                    ? '<span class="badge bg-primary-subtle text-primary-emphasis ms-1">Occupied</span>'
                    : '<span class="badge bg-light text-muted ms-1">Empty</span>');
                const statusBadge = node.status === 'Active'
                    ? '<span class="badge bg-success-subtle text-success-emphasis ms-1">Active</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Inactive</span>';

                wrap.innerHTML = `
                    <div class="d-flex align-items-center py-1 gap-2">
                        ${hasKids ? `<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 tree-expand-btn" data-id="${node.id}" data-wh="${warehouseId}">+</button>` : '<span class="text-muted px-1">•</span>'}
                        <a href="${node.show_url}" class="fw-semibold text-decoration-none text-dark">${node.location_code}</a>
                        <span class="text-muted">(${node.type_name})</span>
                        ${hasKids ? `<span class="badge bg-light text-dark">${node.children_count} child</span>` : ''}
                        ${occBadge}${statusBadge}
                    </div>
                    <div class="tree-children ps-3 d-none" id="tree-kids-${node.id}"></div>
                `;
                targetContainer.appendChild(wrap);
            });

            if (data.has_more) {
                const moreBtn = document.createElement('button');
                moreBtn.type = 'button';
                moreBtn.className = 'btn btn-link btn-sm text-success p-0 mt-1';
                moreBtn.textContent = 'Load more child nodes...';
                moreBtn.addEventListener('click', function() {
                    moreBtn.remove();
                    fetchTreeChunk(warehouseId, parentId, data.next_page, targetContainer);
                });
                targetContainer.appendChild(moreBtn);
            }
        }

        if (treeWhSel && treeContainer) {
            treeWhSel.addEventListener('change', function() {
                if (!treeWhSel.value) {
                    treeContainer.innerHTML = 'Select a warehouse to load root storage nodes.';
                    return;
                }
                treeContainer.innerHTML = 'Loading root nodes...';
                fetchTreeChunk(treeWhSel.value, null, 1, treeContainer);
            });

            document.getElementById('treeViewTabBtn')?.addEventListener('shown.bs.tab', function() {
                if (treeWhSel.value && treeContainer.textContent.includes('Select a warehouse')) {
                    fetchTreeChunk(treeWhSel.value, null, 1, treeContainer);
                }
            });

            treeContainer.addEventListener('click', function(e) {
                const btn = e.target.closest('.tree-expand-btn');
                if (!btn) return;
                const id = btn.dataset.id;
                const wh = btn.dataset.wh;
                const kidsBox = document.getElementById(`tree-kids-${id}`);
                if (!kidsBox) return;
                if (kidsBox.classList.contains('d-none')) {
                    kidsBox.classList.remove('d-none');
                    btn.textContent = '−';
                    if (!kidsBox.dataset.loaded) {
                        kidsBox.dataset.loaded = '1';
                        kidsBox.innerHTML = '<div class="text-muted small">Loading...</div>';
                        fetchTreeChunk(wh, id, 1, kidsBox);
                    }
                } else {
                    kidsBox.classList.add('d-none');
                    btn.textContent = '+';
                }
            });
        }
    })();
    </script>
@endsection
