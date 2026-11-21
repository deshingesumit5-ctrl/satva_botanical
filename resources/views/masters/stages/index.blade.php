@extends('layouts.app')
@section('title', 'Stage Master')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Manufacturing Stage Master</h2>
                <p class="page-subtitle">Configure generic process stages, rules and default parameters.
                </p>
            </div>
            <button type="button" class="btn btn-primary-sattva" data-bs-toggle="modal" data-bs-target="#addStageModal">
                <i class="bi bi-plus-lg me-1"></i> Add Stage
            </button>
        </div>

        <div class="card card-sattva mb-4">
            <div class="card-sattva-body p-3">
                <form action="{{ route('masters.stages.index') }}" method="GET" class="row g-2 align-items-center">
                    <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}"
                            class="form-control" placeholder="Search stage name, code..."></div>
                    <div class="col-md-2">
                        <select name="category" class="form-select">
                            <option value="">All Categories</option>
                            @foreach(['Processing', 'Treatment', 'Separation', 'Drying'] as $cat)
                                <option value="{{ $cat }}" {{ request('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                            <option value="Inactive" {{ request('status') === 'Inactive' ? 'selected' : '' }}>Inactive
                            </option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-dark-filter flex-grow-1">Filter</button>
                        <a href="{{ route('masters.stages.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card card-sattva">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th width="60">#</th>
                            <th>Stage Code</th>
                            <th>Stage Name</th>
                            <th>Category</th>
                            <th>Parameters</th>
                            <th>QC Req.</th>
                            <th>Multi Entry</th>
                            <th>Equip. Mand.</th>
                            <th>Status</th>
                            <th width="140" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($stages as $idx => $stage)
                            <tr>
                                <td>{{ $stages->firstItem() + $idx }}</td>
                                <td class="fw-bold text-success">{{ $stage->stage_code }}</td>
                                <td class="fw-semibold text-dark">{{ $stage->stage_name }}</td>
                                <td><span class="badge bg-light text-dark border">{{ $stage->category }}</span></td>
                                <td>
                                    @if($stage->parameters->count() > 0)
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($stage->parameters->take(3) as $sp)
                                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">{{ $sp->name }}</span>
                                            @endforeach
                                            @if($stage->parameters->count() > 3)
                                                <span class="badge bg-light text-muted border">+{{ $stage->parameters->count() - 3 }}</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-muted small">0</span>
                                    @endif
                                </td>
                                <td>
                                    @if($stage->qc_available)
                                        <span class="badge bg-warning-subtle text-warning border"><i class="bi bi-shield-check me-1"></i>Yes</span>
                                    @else
                                        <span class="text-muted small">No</span>
                                    @endif
                                </td>
                                <td><span class="small">{{ ($stage->allow_multiple_entry ?? true) ? 'Yes' : 'No' }}</span></td>
                                <td><span class="small">{{ ($stage->equipment_mandatory ?? true) ? 'Yes' : 'No' }}</span></td>
                                <td>
                                    <form action="{{ route('masters.stages.toggle-status', $stage) }}" method="POST"
                                        class="d-inline">
                                        @csrf
                                        <button type="button" class="border-0 bg-transparent p-0"
                                            data-confirm-name="{{ $stage->stage_name }}"
                                            onclick="confirmAction('Do you want to toggle status for ' + this.dataset.confirmName + '?', this.closest('form'))">
                                            <span
                                                class="badge-status badge-status-{{ strtolower($stage->status) }}">{{ $stage->status }}</span>
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('masters.stages.show', $stage) }}"
                                        class="btn btn-sm btn-icon btn-outline-secondary me-1"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('masters.stages.edit', $stage) }}"
                                        class="btn btn-sm btn-icon btn-outline-primary me-1"><i class="bi bi-pencil"></i></a>
                                    <button type="button" class="btn btn-sm btn-icon btn-action-delete"
                                        data-url="{{ route('masters.stages.destroy', $stage) }}"
                                        data-name="{{ $stage->stage_name }}" title="Delete"><i
                                            class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center py-4 text-muted">No stages found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($stages->hasPages())
                <div class="card-footer bg-white d-flex justify-content-between align-items-center py-2">
                    <span class="text-muted small">Showing {{ $stages->firstItem() }} to {{ $stages->lastItem() }} of
                        {{ $stages->total() }}</span>
                    {{ $stages->links() }}
                </div>
            @endif
        </div>
    </div>

    <div class="modal fade" id="addStageModal" tabindex="-1">
        <div class="modal-dialog modal-lg sattva-modal-lg">
            <form action="{{ route('masters.stages.store') }}" method="POST" class="modal-content" data-keep-status-select="1">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Add Stage</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    @include('masters.stages._form')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary-sattva">Save</button>
                </div>
            </form>
        </div>
    </div>
@endsection
