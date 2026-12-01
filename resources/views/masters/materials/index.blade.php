@extends('layouts.app')
@section('title', 'Material Master')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="page-title">Material Master</h2>
            <p class="page-subtitle">Manage materials, usage applicability, GST configuration, Draft staging &amp; Opening Stock finalization.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('masters.materials.initial-stock-report') }}" class="btn btn-outline-secondary">
                <i class="bi bi-journal-check me-1"></i> Initial Stock Report
            </a>
            <a href="{{ route('masters.materials.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add Material
            </a>
        </div>
    </div>

    <div class="card card-sattva mb-4">
        <div class="card-sattva-body p-3">
            <form action="{{ route('masters.materials.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Search</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Code, name, HSN, grade...">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Category</label>
                    <select name="category_id" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" {{ (string) request('category_id') === (string) $cat->id ? 'selected' : '' }}>
                                {{ $cat->full_path }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">UOM</label>
                    <select name="uom_id" class="form-select form-select-sm">
                        <option value="">All UOMs</option>
                        @foreach($uoms as $u)
                            <option value="{{ $u->id }}" {{ (string) request('uom_id') === (string) $u->id ? 'selected' : '' }}>{{ $u->display_label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Material Status</label>
                    <select name="material_status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <option value="Draft" {{ request('material_status') === 'Draft' ? 'selected' : '' }}>Draft</option>
                        <option value="Finalized" {{ request('material_status') === 'Finalized' ? 'selected' : '' }}>Finalized</option>
                        <option value="Inactive" {{ request('material_status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-1">Initial Stock</label>
                    <select name="initial_stock_available" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="1" {{ request('initial_stock_available') === '1' ? 'selected' : '' }}>Yes</option>
                        <option value="0" {{ request('initial_stock_available') === '0' ? 'selected' : '' }}>No</option>
                    </select>
                </div>

                @foreach([
                    'inventory_applicable' => 'Inventory',
                    'lot_tracking' => 'Lot Tracking',
                    'purchase_applicable' => 'Purchase',
                    'production_consumption_applicable' => 'Consume',
                    'production_output_applicable' => 'Output',
                    'sales_applicable' => 'Sales',
                ] as $fCol => $fLbl)
                    <div class="col-md-2 col-6">
                        <label class="form-label small mb-1">{{ $fLbl }}</label>
                        <select name="{{ $fCol }}" class="form-select form-select-sm">
                            <option value="">All</option>
                            <option value="1" {{ request($fCol) === '1' ? 'selected' : '' }}>Yes</option>
                            <option value="0" {{ request($fCol) === '0' ? 'selected' : '' }}>No</option>
                        </select>
                    </div>
                @endforeach

                <div class="col-md-2">
                    <label class="form-label small mb-1">Created Date</label>
                    <input type="date" name="created_date" value="{{ request('created_date') }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-dark-filter btn-sm flex-grow-1">Filter</button>
                    <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-sattva">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-responsive-cards">
                <thead class="table-light">
                    <tr>
                        <th>Material Code</th>
                        <th>Material Name</th>
                        <th>Category</th>
                        <th>UOM</th>
                        <th>GST</th>
                        <th>Usage Flags</th>
                        <th>Initial Stock</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th width="180" class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($materials as $mat)
                    @php
                        $mStatus = $mat->material_status ?? ($mat->status === 'Active' ? 'Finalized' : 'Inactive');
                        $statusBadgeClass = match($mStatus) {
                            'Draft' => 'badge-pill badge-pending',
                            'Finalized' => 'badge-status badge-status-active',
                            default => 'badge-status badge-status-inactive',
                        };
                    @endphp
                    <tr>
                        <td data-label="Code" class="fw-bold text-success">{{ $mat->material_code }}</td>
                        <td data-label="Name" class="fw-semibold text-dark">
                            {{ $mat->name }}
                            <small class="d-block text-muted">{{ $mat->material_type }}@if($mat->hsn_code) | HSN: {{ $mat->hsn_code }}@endif</small>
                        </td>
                        <td data-label="Category"><span class="badge bg-light text-dark border">{{ $mat->category ? $mat->category->full_path : ($mat->material_category ?? '-') }}</span></td>
                        <td data-label="UOM">{{ $mat->baseUom->uom_code ?? '-' }}</td>
                        <td data-label="GST" class="small">
                            @if($mat->gst_applicable)
                                <span class="badge bg-success-subtle text-success border">{{ rtrim(rtrim(number_format((float) $mat->gst_rate, 2, '.', ''), '0'), '.') }}%</span>
                            @else
                                <span class="text-muted">N/A</span>
                            @endif
                        </td>
                        <td data-label="Usage Flags" class="small">
                            <div class="d-flex flex-wrap gap-1">
                                @if($mat->purchase_applicable)<span class="badge bg-light text-dark border" title="Purchase">Pur</span>@endif
                                @if($mat->production_consumption_applicable)<span class="badge bg-light text-dark border" title="Production Consumption">Con</span>@endif
                                @if($mat->production_output_applicable)<span class="badge bg-light text-dark border" title="Production Output">Out</span>@endif
                                @if($mat->inventory_applicable)<span class="badge bg-success-subtle text-success border" title="Inventory">Inv</span>@endif
                                @if($mat->sales_applicable)<span class="badge bg-light text-dark border" title="Sales">Sal</span>@endif
                                @if($mat->lot_tracking)<span class="badge bg-light text-dark border" title="Lot Tracking Mandatory">Lot</span>@endif
                            </div>
                        </td>
                        <td data-label="Initial Stock" class="small">
                            @php
                                $initQtyBadge = $mat->initialStock && (float) $mat->initialStock->total_initial_quantity > 0
                                    ? ' (' . rtrim(rtrim(number_format((float) $mat->initialStock->total_initial_quantity, 4, '.', ''), '0'), '.') . ' ' . ($mat->baseUom->uom_code ?? '') . ')'
                                    : '';
                            @endphp
                            @if($mat->initial_stock_posted)
                                <span class="badge bg-success-subtle text-success border">Posted{{ $initQtyBadge }}</span>
                            @elseif($mat->initial_stock_available)
                                <span class="badge bg-warning-subtle text-warning-emphasis border">Configured (Draft){{ $initQtyBadge }}</span>
                            @else
                                <span class="text-muted">No</span>
                            @endif
                        </td>
                        <td data-label="Status">
                            <span class="{{ $statusBadgeClass }}">@if($mStatus === 'Draft')<span class="badge-dot"></span>@endif{{ $mStatus }}</span>
                        </td>
                        <td data-label="Created" class="small text-muted">
                            {{ optional($mat->created_at)->format('d-m-Y') }}
                            @if($mat->createdByUser)<div class="text-muted">{{ $mat->createdByUser->name }}</div>@endif
                        </td>
                        <td data-label="Actions" class="text-end text-nowrap">
                            <a href="{{ route('masters.materials.show', $mat) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"><i class="bi bi-eye"></i></a>
                            <a href="{{ route('masters.materials.edit', $mat) }}" class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit"><i class="bi bi-pencil"></i></a>
                            @if($mStatus === 'Draft')
                                <form action="{{ route('masters.materials.finalize', $mat) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-success me-1" title="Finalize Material"
                                        onclick="confirmAction('Finalize material {{ addslashes($mat->name) }} and post initial stock if configured?', this.closest('form'))">
                                        <i class="bi bi-check2-circle"></i>
                                    </button>
                                </form>
                                <button type="button" class="btn btn-sm btn-icon btn-action-delete" data-url="{{ route('masters.materials.destroy', $mat) }}" data-name="{{ $mat->name }}" title="Delete Draft"><i class="bi bi-trash"></i></button>
                            @else
                                <form action="{{ route('masters.materials.toggle-status', $mat) }}" method="POST" class="d-inline">
                                    @csrf
                                    @php $nextAction = $mat->status === 'Active' ? 'deactivate' : 'activate'; @endphp
                                    <button type="button" class="btn btn-sm btn-icon {{ $mat->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }}" title="{{ ucfirst($nextAction) }}"
                                        onclick="confirmAction('Do you want to {{ $nextAction }} material {{ addslashes($mat->name) }}?', this.closest('form'))">
                                        <i class="bi {{ $mat->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="10" class="text-center py-4 text-muted">No materials found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($materials->hasPages())
        <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
            <span class="text-muted small">Showing {{ $materials->firstItem() }} to {{ $materials->lastItem() }} of {{ $materials->total() }}</span>
            {{ $materials->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
