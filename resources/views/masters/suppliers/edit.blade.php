@extends('layouts.app')
@section('title', 'Edit Supplier')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Supplier: {{ $supplier->name }}</h2>
            <p class="page-subtitle">Supplier Code: {{ $supplier->code }} · Status: {{ $supplier->effective_status }}</p>
        </div>
        <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.suppliers.update', $supplier) }}" method="POST" enctype="multipart/form-data" data-keep-status-select="1">
                @csrf @method('PUT')
                @include('masters.suppliers._form', ['supplier' => $supplier])

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.suppliers.index') }}" class="btn btn-light">Cancel</a>
                    @if(!empty($approvalEnabled) && $supplier->effective_status === 'Draft')
                        <button type="submit" name="workflow_action" value="submit_approval" class="btn btn-outline-success">Submit for Approval</button>
                    @endif
                    <button type="button" class="btn btn-primary-sattva"
                        onclick="confirmEdit('Do you want to update this Supplier?', this.closest('form'))">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('masters.suppliers._picker_script')
@endsection
