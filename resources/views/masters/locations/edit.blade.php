@extends('layouts.app')
@section('title', 'Edit Storage Location — ' . $location->location_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Storage Location — {{ $location->location_code }}</h2>
                <p class="page-subtitle">Update permitted location details (Warehouse, Type, and Parent remain locked).</p>
            </div>
            <a href="{{ route('masters.locations.index', ['warehouse_id' => $location->warehouse_id]) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.locations.update', $location) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @include('masters.locations._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.locations.index', ['warehouse_id' => $location->warehouse_id]) }}" class="btn btn-light">Cancel</a>
                        <button type="button" data-primary-submit="1" class="btn btn-primary-sattva"
                            onclick="const f = this.closest('form'); if (!f.reportValidity || f.reportValidity()) confirmEdit('Update this Storage Location?', f)">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
