@extends('layouts.app')
@section('title', 'Add Location Type')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add Storage Level / Location Type</h2>
                <p class="page-subtitle">Define a configurable physical storage level type and its parent hierarchy rule.</p>
            </div>
            <a href="{{ route('masters.location-types.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.location-types.store') }}" method="POST">
                    @csrf
                    @include('masters.location-types._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.location-types.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Save Location Type</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
