@extends('layouts.app')
@section('title', 'Configure Location Structure')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Configure Warehouse Location Structure</h2>
                <p class="page-subtitle">Define dynamic storage levels, parent-child rules, child counts, and numbering.</p>
            </div>
            <a href="{{ route('masters.location-structures.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.location-structures.store') }}" method="POST">
                    @csrf
                    @include('masters.location-structures._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.location-structures.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" name="save_action" value="draft" data-draft-btn="1" class="btn btn-outline-success">Save as Draft</button>
                        <button type="submit" name="save_action" value="activate" data-primary-submit="1" data-confirm-title="Do you want to confirm and activate this location structure?" class="btn btn-primary-sattva">Confirm & Activate</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
