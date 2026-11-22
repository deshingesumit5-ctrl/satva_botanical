@extends('layouts.app')
@section('title', 'Add Warehouse')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add Warehouse</h2>
                <p class="page-subtitle">Configure a new warehouse and its inventory tracking preferences.</p>
            </div>
            <a href="{{ route('masters.warehouses.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.warehouses.store') }}" method="POST">
                    @csrf
                    @include('masters.warehouses._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.warehouses.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Save Warehouse</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
