@extends('layouts.app')
@section('title', 'Edit Warehouse')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Warehouse — {{ $warehouse->code }}</h2>
                <p class="page-subtitle">Update warehouse details, address, and location tracking settings.</p>
            </div>
            <a href="{{ route('masters.warehouses.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.warehouses.update', $warehouse) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @include('masters.warehouses._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.warehouses.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this Warehouse?', this.closest('form'))">
                            Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
