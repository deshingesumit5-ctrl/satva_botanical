@extends('layouts.app')
@section('title', 'Company Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Company Master</h2>
                <p class="page-subtitle">Manage legal company entities, registered states, GST registrations, and organization links.</p>
            </div>
            <a href="{{ route('masters.companies.create') }}" class="btn btn-primary-sattva">
                <i class="bi bi-plus-lg me-1"></i> Add Company
            </a>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.companies.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-6"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code, name, GSTIN, city..."></div>
                    <div class="col-md-3">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.companies.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Code</th>
                            <th>Company Legal Name</th>
                            <th>City / State</th>
                            <th>Primary GSTIN</th>
                            <th class="text-center">GST Regs</th>
                            <th class="text-center">Plants</th>
                            <th class="text-center">Warehouses</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($companies as $c)
                            <tr>
                                <td class="fw-bold"><a href="{{ route('masters.companies.show', $c) }}" class="text-decoration-none text-dark">{{ $c->company_code ?? ('COMP-' . $c->id) }}</a></td>
                                <td>{{ $c->company_name }}</td>
                                <td class="small">{{ $c->city ? $c->city . ($c->stateMaster ? ', ' . $c->stateMaster->state_name : '') : ($c->stateMaster?->state_name ?? '-') }}</td>
                                <td class="small"><code>{{ $c->gstin ?? 'Not Registered' }}</code></td>
                                <td class="text-center">{{ $c->gst_registrations_count }}</td>
                                <td class="text-center">{{ $c->plants_count }}</td>
                                <td class="text-center">{{ $c->warehouses_count }}</td>
                                <td><x-status-badge :status="$c->status" /></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('masters.companies.show', $c) }}" class="btn btn-sm btn-icon btn-outline-secondary me-1" title="View"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('masters.companies.edit', $c) }}" class="btn btn-sm btn-icon btn-action-edit me-1" title="Edit"><i class="bi bi-pencil"></i></a>
                                    @if($c->id !== 1)
                                        <form action="{{ route('masters.companies.toggle-status', $c) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-icon {{ $c->status === 'Active' ? 'btn-outline-warning' : 'btn-outline-success' }}" title="Toggle Status">
                                                <i class="bi {{ $c->status === 'Active' ? 'bi-pause-circle' : 'bi-check-circle' }}"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center py-4 text-muted">No companies configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($companies->hasPages())
                <div class="p-3 border-top">{{ $companies->links() }}</div>
            @endif
        </div>
    </div>
@endsection
