@extends('layouts.app')
@section('title', 'Storage Location Management')
@section('content')
    @php
        $curSort = request('sort', 'id');
        $curDir = request('dir', 'desc');
        $sortUrl = function (string $col) use ($curSort, $curDir) {
            $nextDir = ($curSort === $col && $curDir === 'asc') ? 'desc' : 'asc';
            return route('masters.locations.index', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
        };
        $sortIcon = function (string $col) use ($curSort, $curDir) {
            if ($curSort !== $col) {
                return '<i class="bi bi-arrow-down-up text-muted ms-1" style="font-size: 0.7rem;"></i>';
            }
            return $curDir === 'asc'
                ? '<i class="bi bi-sort-up text-success ms-1"></i>'
                : '<i class="bi bi-sort-down text-success ms-1"></i>';
        };
    @endphp

    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">Storage Location Management</h2>
                <p class="page-subtitle">Manage physical warehouse hierarchy, lazy tree view, paginated list view, occupancy, and audit trail.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('masters.locations.export-csv', request()->query()) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-download me-1"></i> Export CSV
                </a>
                <a href="{{ route('masters.bulk-locations.create', ['warehouse_id' => $selectedWarehouseId, 'generation_type' => 'Incremental']) }}" class="btn btn-outline-primary">
                    <i class="bi bi-grid-3x3-gap me-1"></i> Incremental Add
                </a>
                <a href="{{ route('masters.locations.create', ['warehouse_id' => $selectedWarehouseId]) }}" class="btn btn-primary-sattva">
                    <i class="bi bi-plus-lg me-1"></i> Add Manual Location
                </a>
            </div>
        </div>

        {{-- Dynamic Dashboard Summary Cards (Section 4.1) --}}
        <div class="row row-cols-2 row-cols-md-5 g-2 mb-3">
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Total Warehouses</div><div class="fs-5 fw-bold">{{ number_format($totalWarehouses) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Total Locations</div><div class="fs-5 fw-bold">{{ number_format($totalLocations) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Active</div><div class="fs-5 fw-bold text-success">{{ number_format($activeLocations) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Inactive</div><div class="fs-5 fw-bold text-secondary">{{ number_format($inactiveLocations) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Non-Inventory Locations</div><div class="fs-5 fw-bold text-muted">{{ number_format($nonInventoryCount) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Occupied Locations</div><div class="fs-5 fw-bold text-primary">{{ number_format($occupiedCount) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Partially Occupied</div><div class="fs-5 fw-bold text-info">{{ number_format($partiallyOccupiedCount) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Full</div><div class="fs-5 fw-bold text-danger">{{ number_format($fullCount) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Empty Eligible</div><div class="fs-5 fw-bold">{{ number_format($emptyEligibleCount) }}</div></div></div>
            <div class="col"><div class="card card-sattva p-3 h-100"><div class="text-muted small">Pending Dependencies</div><div class="fs-5 fw-bold text-warning">{{ number_format($pendingDependenciesCount) }}</div></div></div>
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
                    <div class="col-md-3">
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
                    <div class="col-md-3">
                        <select name="inventory_status" class="form-select">
                            <option value="">All Occupancy</option>
                            <option value="Empty" {{ request('inventory_status') === 'Empty' ? 'selected' : '' }}>Empty</option>
                            <option value="Occupied" {{ request('inventory_status') === 'Occupied' ? 'selected' : '' }}>Occupied</option>
                            <option value="Partially Occupied" {{ request('inventory_status') === 'Partially Occupied' ? 'selected' : '' }}>Partially Occupied</option>
                            <option value="Full" {{ request('inventory_status') === 'Full' ? 'selected' : '' }}>Full</option>
                            <option value="Not Applicable" {{ request('inventory_status') === 'Not Applicable' ? 'selected' : '' }}>Not Applicable (Non-Storage)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="is_inventory_storage" class="form-select">
                            <option value="">Inv Storage: All</option>
                            <option value="1" {{ request('is_inventory_storage') === '1' ? 'selected' : '' }}>Allowed: Yes</option>
                            <option value="0" {{ request('is_inventory_storage') === '0' ? 'selected' : '' }}>Allowed: No</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="created_from" value="{{ request('created_from') }}" class="form-control" title="Created From">
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="created_to" value="{{ request('created_to') }}" class="form-control" title="Created To">
                    </div>
                    <div class="col-md-4 d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-dark-filter px-4">Filter</button>
                        <a href="{{ route('masters.locations.index') }}" class="btn btn-outline-secondary">Reset</a>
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
                                        <th><a href="{{ $sortUrl('id') }}" class="text-decoration-none text-reset">Location ID{!! $sortIcon('id') !!}</a></th>
                                        <th><a href="{{ $sortUrl('warehouse_code') }}" class="text-decoration-none text-reset">Warehouse Code{!! $sortIcon('warehouse_code') !!}</a></th>
                                        <th><a href="{{ $sortUrl('warehouse_name') }}" class="text-decoration-none text-reset">Warehouse Name{!! $sortIcon('warehouse_name') !!}</a></th>
                                        <th><a href="{{ $sortUrl('location_code') }}" class="text-decoration-none text-reset">Location Code{!! $sortIcon('location_code') !!}</a></th>
                                        <th><a href="{{ $sortUrl('name') }}" class="text-decoration-none text-reset">Location Name{!! $sortIcon('name') !!}</a></th>
                                        <th><a href="{{ $sortUrl('location_type') }}" class="text-decoration-none text-reset">Location Type{!! $sortIcon('location_type') !!}</a></th>
                                        <th>Parent</th>
                                        <th><a href="{{ $sortUrl('hierarchy_path') }}" class="text-decoration-none text-reset">Hierarchy Path{!! $sortIcon('hierarchy_path') !!}</a></th>
                                        <th class="text-center">Children</th>
                                        <th class="text-center"><a href="{{ $sortUrl('is_inventory_storage') }}" class="text-decoration-none text-reset">Inv Storage{!! $sortIcon('is_inventory_storage') !!}</a></th>
                                        <th class="text-end"><a href="{{ $sortUrl('capacity') }}" class="text-decoration-none text-reset">Capacity{!! $sortIcon('capacity') !!}</a></th>
                                        <th class="text-end">Occupancy</th>
                                        <th>UOM</th>
                                        <th>Inventory Status</th>
                                        <th><a href="{{ $sortUrl('status') }}" class="text-decoration-none text-reset">Status{!! $sortIcon('status') !!}</a></th>
                                        <th><a href="{{ $sortUrl('created_at') }}" class="text-decoration-none text-reset">Created Date{!! $sortIcon('created_at') !!}</a></th>
                                        <th>Created By</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($locations as $loc)
                                        @php
                                            $qty = (float) ($stockByLoc[$loc->id] ?? 0);
                                            $invStatus = $loc->inventoryStatusLabel($qty);
                                            $invBadge = match ($invStatus) {
                                                'Full' => 'bg-danger-subtle text-danger-emphasis',
                                                'Partially Occupied' => 'bg-info-subtle text-info-emphasis',
                                                'Occupied' => 'bg-primary-subtle text-primary-emphasis',
                                                'Empty' => 'bg-light text-muted border',
                                                default => 'bg-secondary-subtle text-secondary-emphasis',
                                            };
                                            $capUomCode = $loc->capacityUom?->uom_code ?? $loc->capacityUom?->code ?? '-';
                                        @endphp
                                        <tr>
                                            <td><input type="checkbox" class="form-check-input loc-row-check" name="location_ids[]" value="{{ $loc->id }}"></td>
                                            <td class="small text-muted">#{{ $loc->id }}</td>
                                            <td class="small text-nowrap">{{ $loc->warehouse?->code ?? '-' }}</td>
                                            <td class="small">{{ $loc->warehouse?->name ?? '-' }}</td>
                                            <td class="fw-bold text-nowrap"><a href="{{ route('masters.locations.show', $loc) }}" class="text-decoration-none text-dark">{{ $loc->location_code }}</a></td>
                                            <td>{{ $loc->name }}</td>
                                            <td><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $loc->locationType?->name ?? 'General' }}</span></td>
                                            <td class="small text-muted">{{ $loc->parent?->location_code ?? 'Root' }}</td>
                                            <td class="small text-muted font-monospace" style="max-width: 240px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $loc->full_hierarchy }}">{{ $loc->full_hierarchy }}</td>
                                            <td class="text-center">{{ $loc->children_count }}</td>
                                            <td class="text-center">
                                                <span class="badge {{ $loc->is_inventory_storage ? 'bg-success-subtle text-success-emphasis' : 'bg-light text-muted border' }}">
                                                    {{ $loc->is_inventory_storage ? 'Yes' : 'No' }}
                                                </span>
                                            </td>
                                            <td class="text-end small">{{ $loc->capacity !== null ? (float) $loc->capacity : '-' }}</td>
                                            <td class="text-end small fw-semibold">{{ $loc->is_inventory_storage ? round($qty, 4) : '-' }}</td>
                                            <td class="small">{{ $loc->capacity !== null ? $capUomCode : '-' }}</td>
                                            <td class="small text-nowrap"><span class="badge {{ $invBadge }}">{{ $invStatus }}</span></td>
                                            <td><x-status-badge :status="$loc->status" /></td>
                                            <td class="small text-nowrap">{{ $loc->created_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                            <td class="small">{{ $loc->createdByUser?->name ?? 'System' }}</td>
                                            <td class="text-end text-nowrap">
                                                <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                                    <a href="{{ route('masters.locations.show', $loc) }}" class="btn btn-sm btn-icon btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                                    <a href="{{ route('masters.locations.edit', $loc) }}" class="btn btn-sm btn-icon btn-action-edit" title="Edit"><i class="bi bi-pencil"></i></a>
                                                    <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.locations.destroy', $loc) }}" data-name="{{ $loc->location_code }}" title="Delete"><i class="bi bi-trash"></i></button>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="19" class="text-center py-4 text-muted">No storage locations found matching your filters.</td></tr>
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

            <div class="tab-pane fade" id="tabTreeView"
                data-tree-nodes-url="{{ route('masters.locations.tree-nodes') }}"
                data-tree-search-url="{{ route('masters.locations.tree-search') }}">
                <div class="card card-sattva p-3">
                    <div class="row g-2 align-items-center mb-3">
                        <div class="col-md-4">
                            <select id="treeWarehouseSelect" class="form-select">
                                <option value="">Select Warehouse to Browse Tree</option>
                                @foreach($warehouses as $w)
                                    <option value="{{ $w->id }}" {{ (string) $selectedWarehouseId === (string) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <div class="input-group">
                                <input type="text" id="treeSearchInput" class="form-control" placeholder="Search & locate node by code or name...">
                                <button type="button" class="btn btn-outline-success" id="treeSearchBtn">
                                    <i class="bi bi-search me-1"></i> Locate
                                </button>
                                <button type="button" class="btn btn-outline-secondary d-none" id="treeSearchClearBtn" title="Clear">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3 text-muted small">
                            Lazy loads 100 nodes per expand.
                        </div>
                    </div>
                    <div id="treeSearchResults" class="mb-2 d-none"></div>
                    <div id="locationTreeContainer" class="border rounded p-3 bg-light small">
                        Select a warehouse to load root storage nodes.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        if (window._sattvaLocTreeBound) {
            return;
        }
        window._sattvaLocTreeBound = true;

        function escapeHtml(val) {
            return String(val ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function occBadgeFor(node) {
            if (!node.is_inventory_storage) {
                return '<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Not Applicable</span>';
            }
            const st = node.occupancy_status || (node.occupied ? 'Occupied' : 'Empty');
            const cls = st === 'Full'
                ? 'bg-danger-subtle text-danger-emphasis'
                : (st === 'Partially Occupied'
                    ? 'bg-info-subtle text-info-emphasis'
                    : (st === 'Occupied' ? 'bg-primary-subtle text-primary-emphasis' : 'bg-light text-muted border'));
            return `<span class="badge ${cls} ms-1">${escapeHtml(st)}</span>`;
        }

        async function fetchTreeChunk(warehouseId, parentId, page, targetContainer, ensureId = null) {
            const pane = document.getElementById('tabTreeView');
            const nodesUrl = pane?.dataset.treeNodesUrl || '{{ route('masters.locations.tree-nodes') }}';
            const params = new URLSearchParams({ warehouse_id: warehouseId, page: String(page) });
            if (parentId) params.set('parent_id', String(parentId));
            if (ensureId) params.set('ensure_id', String(ensureId));

            const res = await fetch(`${nodesUrl}?${params.toString()}`, {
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
                wrap.dataset.nodeId = String(node.id);
                const hasKids = node.children_count > 0;
                const statusBadge = node.status === 'Active'
                    ? '<span class="badge bg-success-subtle text-success-emphasis ms-1">Active</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Inactive</span>';

                wrap.innerHTML = `
                    <div class="d-flex align-items-center py-1 gap-2 tree-node-row" data-node-id="${node.id}">
                        ${hasKids ? `<button type="button" class="btn btn-sm btn-outline-success py-0 px-1 tree-expand-btn" data-id="${node.id}" data-wh="${warehouseId}">+</button>` : '<span class="text-muted px-1">•</span>'}
                        <a href="${escapeHtml(node.show_url)}" class="fw-semibold text-decoration-none text-dark">${escapeHtml(node.location_code)} — ${escapeHtml(node.name)}</a>
                        <span class="text-muted">(${escapeHtml(node.type_name)})</span>
                        ${hasKids ? `<span class="badge bg-light text-dark">${node.children_count} child</span>` : ''}
                        ${occBadgeFor(node)}${statusBadge}
                    </div>
                    <div class="tree-children ps-3 d-none" id="tree-kids-${node.id}"></div>
                `;
                targetContainer.appendChild(wrap);
            });

            if (data.has_more) {
                const moreBtn = document.createElement('button');
                moreBtn.type = 'button';
                moreBtn.className = 'btn btn-link btn-sm text-success p-0 mt-1 tree-load-more-btn';
                moreBtn.dataset.warehouseId = String(warehouseId);
                moreBtn.dataset.parentId = parentId ? String(parentId) : '';
                moreBtn.dataset.nextPage = String(data.next_page);
                moreBtn.textContent = 'Load more child nodes...';
                targetContainer.appendChild(moreBtn);
            }
        }

        async function expandToPath(warehouseId, pathIds) {
            const treeContainer = document.getElementById('locationTreeContainer');
            if (!treeContainer || !pathIds || pathIds.length === 0) return;

            treeContainer.querySelectorAll('.tree-node-row.bg-warning-subtle').forEach(el => {
                el.classList.remove('bg-warning-subtle', 'rounded', 'px-2', 'border', 'border-warning');
            });

            await fetchTreeChunk(warehouseId, null, 1, treeContainer, pathIds[0]);

            for (let i = 0; i < pathIds.length; i++) {
                const nodeId = pathIds[i];
                const isTarget = i === pathIds.length - 1;
                const row = treeContainer.querySelector(`.tree-node-row[data-node-id="${nodeId}"]`);
                if (!row) break;

                if (isTarget) {
                    row.classList.add('bg-warning-subtle', 'rounded', 'px-2', 'border', 'border-warning');
                    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    break;
                }

                const btn = row.querySelector('.tree-expand-btn');
                const kidsBox = document.getElementById(`tree-kids-${nodeId}`);
                if (btn && kidsBox) {
                    kidsBox.classList.remove('d-none');
                    btn.textContent = '−';
                    kidsBox.dataset.loaded = '1';
                    kidsBox.innerHTML = '<div class="text-muted small">Loading...</div>';
                    await fetchTreeChunk(warehouseId, nodeId, 1, kidsBox, pathIds[i + 1]);
                }
            }
        }

        async function runTreeSearch() {
            const pane = document.getElementById('tabTreeView');
            const treeWhSel = document.getElementById('treeWarehouseSelect');
            const searchInp = document.getElementById('treeSearchInput');
            const resultsBox = document.getElementById('treeSearchResults');
            const clearBtn = document.getElementById('treeSearchClearBtn');
            const searchUrl = pane?.dataset.treeSearchUrl || '{{ route('masters.locations.tree-search') }}';

            if (!treeWhSel || !treeWhSel.value || !searchInp || !resultsBox) return;
            const q = searchInp.value.trim();
            if (!q) {
                resultsBox.classList.add('d-none');
                resultsBox.innerHTML = '';
                if (clearBtn) clearBtn.classList.add('d-none');
                return;
            }
            if (clearBtn) clearBtn.classList.remove('d-none');

            const qs = new URLSearchParams({ warehouse_id: treeWhSel.value, q });
            const res = await fetch(`${searchUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            const matches = data.matches || [];

            if (matches.length === 0) {
                resultsBox.innerHTML = '<div class="alert alert-light border py-2 px-3 small mb-0">No matching nodes found in this warehouse.</div>';
                resultsBox.classList.remove('d-none');
                return;
            }

            resultsBox.innerHTML = '<div class="small text-muted mb-1">Matching nodes (click to jump in tree):</div><div class="d-flex flex-wrap gap-1">' +
                matches.map((m, idx) => `<button type="button" class="btn btn-sm ${idx === 0 ? 'btn-success' : 'btn-outline-success'} tree-jump-btn" data-path='${JSON.stringify(m.path_ids)}'>${escapeHtml(m.location_code)} — ${escapeHtml(m.name)}</button>`).join('') +
                '</div>';
            resultsBox.classList.remove('d-none');

            await expandToPath(treeWhSel.value, matches[0].path_ids);
        }

        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'treeWarehouseSelect') {
                const treeContainer = document.getElementById('locationTreeContainer');
                const resultsBox = document.getElementById('treeSearchResults');
                if (resultsBox) {
                    resultsBox.classList.add('d-none');
                    resultsBox.innerHTML = '';
                }
                if (!e.target.value) {
                    if (treeContainer) treeContainer.innerHTML = 'Select a warehouse to load root storage nodes.';
                    return;
                }
                if (treeContainer) {
                    treeContainer.innerHTML = 'Loading root nodes...';
                    fetchTreeChunk(e.target.value, null, 1, treeContainer);
                }
            }
        });

        document.addEventListener('shown.bs.tab', function(e) {
            if (e.target && e.target.id === 'treeViewTabBtn') {
                const treeWhSel = document.getElementById('treeWarehouseSelect');
                const treeContainer = document.getElementById('locationTreeContainer');
                if (treeWhSel && treeWhSel.value && treeContainer && treeContainer.textContent.includes('Select a warehouse')) {
                    fetchTreeChunk(treeWhSel.value, null, 1, treeContainer);
                }
            }
        });

        document.addEventListener('click', function(e) {
            const expandBtn = e.target.closest('#locationTreeContainer .tree-expand-btn');
            if (expandBtn) {
                const id = expandBtn.dataset.id;
                const wh = expandBtn.dataset.wh;
                const kidsBox = document.getElementById(`tree-kids-${id}`);
                if (!kidsBox) return;
                if (kidsBox.classList.contains('d-none')) {
                    kidsBox.classList.remove('d-none');
                    expandBtn.textContent = '−';
                    if (!kidsBox.dataset.loaded) {
                        kidsBox.dataset.loaded = '1';
                        kidsBox.innerHTML = '<div class="text-muted small">Loading...</div>';
                        fetchTreeChunk(wh, id, 1, kidsBox);
                    }
                } else {
                    kidsBox.classList.add('d-none');
                    expandBtn.textContent = '+';
                }
                return;
            }

            const moreBtn = e.target.closest('#locationTreeContainer .tree-load-more-btn');
            if (moreBtn) {
                const parentContainer = moreBtn.parentElement;
                const wh = moreBtn.dataset.warehouseId;
                const pid = moreBtn.dataset.parentId || null;
                const nextPage = Number(moreBtn.dataset.nextPage || 2);
                moreBtn.remove();
                fetchTreeChunk(wh, pid, nextPage, parentContainer);
                return;
            }

            if (e.target.closest('#treeSearchBtn')) {
                runTreeSearch();
                return;
            }

            if (e.target.closest('#treeSearchClearBtn')) {
                const searchInp = document.getElementById('treeSearchInput');
                const resultsBox = document.getElementById('treeSearchResults');
                const clearBtn = document.getElementById('treeSearchClearBtn');
                if (searchInp) searchInp.value = '';
                if (resultsBox) {
                    resultsBox.classList.add('d-none');
                    resultsBox.innerHTML = '';
                }
                if (clearBtn) clearBtn.classList.add('d-none');
                return;
            }

            const jumpBtn = e.target.closest('.tree-jump-btn');
            if (jumpBtn) {
                const treeWhSel = document.getElementById('treeWarehouseSelect');
                const pathIds = JSON.parse(jumpBtn.dataset.path || '[]');
                if (treeWhSel && treeWhSel.value && pathIds.length) {
                    expandToPath(treeWhSel.value, pathIds);
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.target && e.target.id === 'treeSearchInput' && e.key === 'Enter') {
                e.preventDefault();
                runTreeSearch();
            }
        });
    })();
    </script>
@endsection
