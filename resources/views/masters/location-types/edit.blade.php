@extends('layouts.app')
@section('title', 'Edit Location Type')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Location Type — {{ $locationType->code }}</h2>
                <p class="page-subtitle">Update hierarchy and inventory storage settings for this storage level.</p>
            </div>
            <a href="{{ route('masters.location-types.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.location-types.update', $locationType) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @include('masters.location-types._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.location-types.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Update this Location Type?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
