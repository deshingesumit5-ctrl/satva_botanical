@extends('layouts.app')
@section('title', 'Add New UOM')
@section('content')
    <div class="container-fluid px-0" style="max-width: 650px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add New UOM</h2>
                <p class="page-subtitle">Define a unit of measurement and its decimal precision.</p>
            </div>
            <a href="{{ route('masters.uoms.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.uoms.store') }}" method="POST" data-keep-select="1">
                    @csrf
                    @include('masters.uoms._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.uoms.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Save UOM</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
