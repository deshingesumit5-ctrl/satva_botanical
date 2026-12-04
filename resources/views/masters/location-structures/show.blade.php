@extends('layouts.app')
@section('title', 'Location Structure Preview — ' . $locationStructure->configuration_code)
@section('content')
    @php
        $statusBadgeCls = match($locationStructure->status) {
            'Active' => 'bg-success-subtle text-success-emphasis',
            'Confirmed' => 'bg-info-subtle text-info-emphasis',
            'Draft' => 'bg-warning-subtle text-warning-emphasis',
            default => 'bg-secondary-subtle text-secondary-emphasis',
        };
        $tree = $preview['tree'] ?? ['warehouse_code' => $locationStructure->warehouse?->code ?? 'WH', 'warehouse_name' => $locationStructure->warehouse?->name ?? '', 'total_levels' => 0, 'expected_total' => 0, 'children' => []];
        $validation = $preview['validation'] ?? ['valid' => true, 'issues' => []];
        $inactiveDetails = $locationStructure->details->where('status', 'Inactive')->values();

        $renderTreeNodes = function (array $nodes) use (&$renderTreeNodes): string {
            if (empty($nodes)) {
                return '';
            }
            $html = '';
            foreach ($nodes as $node) {
                $hasKids = !empty($node['children']);
                $samples = $node['sample_codes'] ?? [];
                $firstCode = $node['sample_first_code'] ?? ($samples[0] ?? '-');
                $secondCode = $node['sample_second_code'] ?? null;
                $lastCode = $node['sample_last_code'] ?? null;
                $remaining = (int) ($node['remaining_count'] ?? 0);
                $invBadge = !empty($node['allow_inventory_storage'])
                    ? '<span class="badge bg-success-subtle text-success-emphasis">Inv: Yes</span>'
                    : '<span class="badge bg-light text-muted border">Inv: No</span>';

                $html .= '<div class="ms-3 ps-2 border-start mt-2 ls-tree-node">';
                $html .= '<div class="d-flex align-items-center flex-wrap gap-2 py-1">';
                $html .= '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 ls-tree-toggle" aria-expanded="true" title="Expand/Collapse Level"><i class="bi bi-chevron-down"></i></button>';
                $html .= '<span class="fw-semibold text-dark">Seq ' . (int) $node['sequence'] . ' &middot; ' . e($node['location_type']) . '</span>';
                $html .= '<span class="text-muted">(' . e($node['location_type_code']) . ')</span>';
                $html .= '<span class="badge bg-light text-dark border">' . number_format((int) $node['children_per_parent']) . ' / parent</span>';
                $html .= '<span class="badge bg-success-subtle text-success-emphasis">Expected: ' . number_format((int) $node['expected_count']) . '</span>';
                $html .= $invBadge;
                $html .= '</div>';

                $html .= '<div class="ls-tree-children ms-3 ps-2 border-start">';
                if ($hasKids) {
                    $html .= '<div class="py-1">';
                    $html .= '<span class="badge bg-light text-dark border me-1">Sample #1</span><code>' . e($firstCode) . '</code>';
                    $html .= '</div>';
                    $html .= $renderTreeNodes($node['children']);
                    if ($remaining > 0 || ($secondCode && $lastCode && $secondCode !== $lastCode)) {
                        $html .= '<div class="text-muted py-1">';
                        if ($secondCode) {
                            $html .= '<code>' . e($secondCode) . '</code> ';
                        }
                        if ($remaining > 0) {
                            $html .= '<span class="mx-1">&hellip; (' . number_format($remaining) . ' more under parent) &hellip;</span> ';
                        }
                        if ($lastCode && $lastCode !== $firstCode && $lastCode !== $secondCode) {
                            $html .= '<code>' . e($lastCode) . '</code>';
                        }
                        $html .= '</div>';
                    } elseif ($secondCode) {
                        $html .= '<div class="py-1"><code>' . e($secondCode) . '</code></div>';
                    }
                } else {
                    $html .= '<div class="d-flex flex-wrap align-items-center gap-1 py-1">';
                    if ((int) $node['children_per_parent'] <= 4) {
                        foreach ($samples as $code) {
                            $html .= '<code>' . e($code) . '</code>';
                        }
                    } else {
                        if ($firstCode) {
                            $html .= '<code>' . e($firstCode) . '</code>';
                        }
                        if ($secondCode) {
                            $html .= '<code>' . e($secondCode) . '</code>';
                        }
                        if ($remaining > 0) {
                            $html .= '<span class="text-muted mx-1">&hellip; (' . number_format($remaining) . ' more) &hellip;</span>';
                        }
                        if ($lastCode && $lastCode !== $firstCode) {
                            $html .= '<code>' . e($lastCode) . '</code>';
                        }
                    }
                    $html .= '</div>';
                }
                $html .= '</div>';
                $html .= '</div>';
            }
            return $html;
        };
    @endphp

    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h2 class="page-title">{{ $locationStructure->configuration_name }} <span class="text-muted fs-5">(V{{ $locationStructure->version_number }})</span></h2>
                <p class="page-subtitle mb-0">
                    Config Code: <strong>{{ $locationStructure->configuration_code }}</strong> |
                    Warehouse: <strong>{{ $locationStructure->warehouse?->code }} - {{ $locationStructure->warehouse?->name }}</strong> |
                    Status: <strong>{{ $locationStructure->status }}</strong>
                </p>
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
                <a href="{{ route('masters.bulk-locations.index', ['warehouse_id' => $locationStructure->warehouse_id]) }}" class="btn btn-outline-primary">
                    <i class="bi bi-grid-3x3-gap me-1"></i> View Generation Summary
                </a>
                @if($generatedCount > 0)
                    <a href="{{ route('masters.locations.index', ['warehouse_id' => $locationStructure->warehouse_id]) }}" class="btn btn-outline-success">
                        <i class="bi bi-geo-alt me-1"></i> View Locations
                    </a>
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
            <div class="col-md-3"><div class="card card-sattva p-3"><div class="text-muted small">Configuration Status</div><div class="mt-1"><span class="badge fs-6 {{ $statusBadgeCls }}">{{ $locationStructure->status }}</span></div></div></div>
        </div>

        {{-- Section 5 & Section 16 Header & Audit Metadata --}}
        <div class="card card-sattva mb-4">
            <div class="card-sattva-header"><h6 class="mb-0 fw-bold">Configuration Profile & Lifecycle Audit</h6></div>
            <div class="card-sattva-body p-3">
                <div class="row g-3 small">
                    <div class="col-md-3">
                        <div class="text-muted">Configuration Code</div>
                        <div class="fw-bold text-dark">{{ $locationStructure->configuration_code }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Warehouse Code</div>
                        <div class="fw-semibold text-dark">{{ $locationStructure->warehouse?->code ?? '-' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Warehouse Name</div>
                        <div class="fw-semibold text-dark">{{ $locationStructure->warehouse?->name ?? '-' }}</div>
                    </div>
                    <div class="col-md-3">
                        <div class="text-muted">Effective From</div>
                        <div class="fw-semibold text-dark">{{ $locationStructure->effective_from?->format('d-m-Y') ?? '-' }}</div>
                    </div>

                    <div class="col-md-4">
                        <div class="text-muted">Created By / At</div>
                        <div class="text-dark">
                            <strong>{{ $locationStructure->createdByUser?->name ?? '-' }}</strong>
                            @if($locationStructure->created_at)
                                <span class="text-muted">({{ $locationStructure->created_at->format('d-m-Y H:i') }})</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Confirmed By / At</div>
                        <div class="text-dark">
                            <strong>{{ $locationStructure->confirmedByUser?->name ?? '-' }}</strong>
                            @if($locationStructure->confirmed_at)
                                <span class="text-muted">({{ $locationStructure->confirmed_at->format('d-m-Y H:i') }})</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted">Activated By / At</div>
                        <div class="text-dark">
                            <strong>{{ $locationStructure->activatedByUser?->name ?? '-' }}</strong>
                            @if($locationStructure->activated_at)
                                <span class="text-muted">({{ $locationStructure->activated_at->format('d-m-Y H:i') }})</span>
                            @endif
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="text-muted">Remarks</div>
                        <div class="text-dark">{{ $locationStructure->remarks ?: '-' }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 10 Expandable Hierarchy Tree Preview --}}
        <div class="card card-sattva mb-4" id="showHierarchyTreeCard">
            <div class="card-sattva-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-panel-toggle" data-target="#lsShowTreeCollapse" aria-expanded="true" title="Toggle Hierarchy Tree Preview">
                        <i class="bi bi-chevron-down"></i>
                    </button>
                    <h6 class="mb-0 fw-bold">Hierarchy Tree Preview</h6>
                    <span class="badge {{ $validation['valid'] ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">
                        {{ $validation['valid'] ? 'Valid Hierarchy' : count($validation['issues']) . ' Issue(s)' }}
                    </span>
                </div>
                <div class="d-flex align-items-center gap-2 small">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-expand-all" data-tree-container="#lsShowTreeBody">Expand All</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ls-tree-collapse-all" data-tree-container="#lsShowTreeBody">Collapse All</button>
                </div>
            </div>
            <div id="lsShowTreeCollapse" class="card-sattva-body p-3">
                @if(!$validation['valid'])
                    <div class="alert alert-warning py-2 px-3 small mb-3">
                        <ul class="mb-0 ps-3">
                            @foreach($validation['issues'] as $issue)
                                <li>{{ $issue }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div id="lsShowTreeBody" class="small">
                    @if(empty($tree['children']))
                        <div class="text-muted">No active hierarchy levels configured.</div>
                    @else
                        <div class="ls-tree-node">
                            <div class="d-flex align-items-center flex-wrap gap-2 py-1">
                                <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 ls-tree-toggle" aria-expanded="true" title="Expand/Collapse Warehouse"><i class="bi bi-chevron-down"></i></button>
                                <span class="fw-bold text-dark">Warehouse: {{ $tree['warehouse_code'] }} &ndash; {{ $tree['warehouse_name'] }}</span>
                                <span class="badge bg-light text-dark border">{{ $tree['total_levels'] }} Active Level(s)</span>
                                <span class="badge bg-success text-white">Expected Total: {{ number_format($tree['expected_total']) }}</span>
                            </div>
                            <div class="ls-tree-children">
                                {!! $renderTreeNodes($tree['children']) !!}
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">Dynamic Hierarchy & Sample Code Preview</h6>
                @if($inactiveDetails->isNotEmpty())
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $inactiveDetails->count() }} Inactive Draft Level(s) Excluded</span>
                @endif
            </div>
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
