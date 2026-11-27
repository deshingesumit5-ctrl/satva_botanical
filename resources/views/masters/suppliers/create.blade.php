@extends('layouts.app')
@section('title', 'Create Supplier')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Create Supplier</h2>
            <p class="page-subtitle">Register vendor, botanical collector or solvent distributor with multi-state GST, banking & commercial terms.</p>
        </div>
        <a href="{{ route('masters.suppliers.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.suppliers.store') }}" method="POST" enctype="multipart/form-data" data-keep-status-select="1">
                @csrf
                @include('masters.suppliers._form')

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.suppliers.index') }}" class="btn btn-light">Cancel</a>
                    @if(!empty($approvalEnabled))
                        <button type="submit" name="workflow_action" value="save_draft" class="btn btn-outline-secondary">Save as Draft</button>
                        <button type="submit" name="workflow_action" value="submit_approval" class="btn btn-primary-sattva">Submit for Approval</button>
                    @else
                        <button type="submit" class="btn btn-primary-sattva">Create Supplier</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>

@include('masters.suppliers._picker_script')
@endsection
