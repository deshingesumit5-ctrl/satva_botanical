@extends('layouts.app')
@section('title', 'Add Manual Storage Location')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add Manual Storage Location</h2>
                <p class="page-subtitle">Create an individual storage location under an active warehouse and parent node.</p>
            </div>
            <a href="{{ route('masters.locations.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.locations.store') }}" method="POST">
                    @csrf
                    @include('masters.locations._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.locations.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" data-primary-submit="1" class="btn btn-primary-sattva">Save Storage Location</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
