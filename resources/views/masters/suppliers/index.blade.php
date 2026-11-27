@extends('layouts.app')
@section('title', 'Supplier Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <h2 class="page-title">Supplier & Vendor Master</h2>
                <p class="page-subtitle">Centralized supplier directory with multi-state GST, banking, commercial terms and approval lifecycle.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('masters.suppliers.export') }}" class="btn btn-outline-secondary" data-action="export">
                    <i class="bi bi-download me-1"></i> Export CSV
                </a>
                <a href="{{ route('masters.suppliers.create') }}" class="btn btn-primary-sattva">
                    <i class="bi bi-plus-lg me-1"></i> Add Supplier
                </a>
            </div>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.suppliers.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <input type="text" name="search" value="{{ request('search') }}" class="form-control"
                            placeholder="Code, name, PAN, GSTIN, mobile...">
                    </div>
                    <div class="col-md-2">
                        <select name="supplier_type" class="form-select">
                            <option value="">All Supplier Types</option>
                            @foreach($supplierTypes ?? [] as $st)
                                <option value="{{ $st }}" {{ request('supplier_type') === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="business_type" class="form-select">
                            <option value="">All Business Types</option>
                            @foreach($businessTypes ?? [] as $bt)
                                <option value="{{ $bt }}" {{ request('business_type') === $bt ? 'selected' : '' }}>{{ $bt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="state_id" class="form-select">
                            <option value="">All States</option>
                            @foreach($states ?? [] as $st)
                                <option value="{{ $st->id }}" {{ (string) request('state_id') === (string) $st->id ? 'selected' : '' }}>{{ $st->display_label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1">
                        <select name="gst_registered" class="form-select">
                            <option value="">GST</option>
                            <option value="1" {{ request('gst_registered') === '1' ? 'selected' : '' }}>Reg</option>
                            <option value="0" {{ request('gst_registered') === '0' ? 'selected' : '' }}>Unreg</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            @foreach(['Active', 'Draft', 'Pending Approval', 'Inactive', 'Blocked'] as $ss)
                                <option value="{{ $ss }}" {{ request('status') === $ss ? 'selected' : '' }}>{{ $ss }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2"><input type="text" name="city" value="{{ request('city') }}" class="form-control" placeholder="City"></div>
                    <div class="col-md-2"><input type="date" name="created_from" value="{{ request('created_from') }}" class="form-control" title="Created From"></div>
                    <div class="col-md-2"><input type="date" name="created_to" value="{{ request('created_to') }}" class="form-control" title="Created To"></div>
                    <div class="col-md-6 d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-dark-filter px-4">Filter</button>
                        <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="50">#</th>
                            <th>Supplier Code</th>
                            <th>Supplier Name & Type</th>
                            <th>PAN</th>
                            <th>Primary Contact & Mobile</th>
                            <th>GST Status & Primary GSTIN</th>
                            <th>State</th>
                            <th>Credit Period</th>
                            <th>Status</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($suppliers as $idx => $sup)
                            @php
                                $effStatus = $sup->effective_status;
                                $creditDays = $sup->activeCommercialTerm?->credit_period_days;
                            @endphp
                            <tr>
                                <td>{{ $suppliers->firstItem() + $idx }}</td>
                                <td class="fw-bold text-success">{{ $sup->code }}</td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $sup->name }}</div>
                                    <small class="text-muted">
                                        {{ $sup->supplier_type ?: 'Vendor' }}
                                        @if($sup->business_type) · {{ $sup->business_type }}@endif
                                    </small>
                                </td>
                                <td><code>{{ $sup->pan ?: '-' }}</code></td>
                                <td>
                                    <div>{{ $sup->contact_person ?? '-' }}</div>
                                    <small class="text-muted">{{ $sup->mobile ?? '-' }}</small>
                                </td>
                                <td>
                                    <span class="badge {{ $sup->gst_registered ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' }}">
                                        {{ $sup->gst_registered ? 'Registered' : 'Unregistered' }}
                                    </span>
                                    @if($sup->gstin)<div><code class="small">{{ $sup->gstin }}</code></div>@endif
                                </td>
                                <td class="small">{{ $sup->stateMaster?->display_label ?? ($sup->state ?: '-') }}</td>
                                <td class="small">{{ $creditDays !== null ? ($creditDays . ' Days') : ($sup->payment_terms ?: '-') }}</td>
                                <td>
                                    <form action="{{ route('masters.suppliers.toggle-status', $sup) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="button" class="border-0 bg-transparent p-0"
                                            onclick="confirmAction('Toggle status for {{ $sup->name }}?', this.closest('form'))">
                                            <span class="badge-status badge-status-{{ $effStatus === 'Active' ? 'active' : 'inactive' }}">{{ $effStatus }}</span>
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('masters.suppliers.show', $sup) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('masters.suppliers.edit', $sup) }}" class="btn btn-sm btn-icon btn-outline-primary me-1" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                        data-url="{{ route('masters.suppliers.destroy', $sup) }}" data-name="{{ $sup->name }}" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">No suppliers found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($suppliers->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $suppliers->firstItem() }} to {{ $suppliers->lastItem() }} of {{ $suppliers->total() }}</span>
                    {{ $suppliers->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
