@extends('layouts.app')
@section('title', 'Add State Master')
@section('content')
    <div class="container-fluid px-0" style="max-width: 720px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Add State / GST Code</h2>
                <p class="page-subtitle">Configure state or union territory and GST state code.</p>
            </div>
            <a href="{{ route('masters.states.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.states.store') }}" method="POST" data-keep-select="1">
                    @csrf
                    @include('masters.states._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.states.index') }}" class="btn btn-light">Cancel</a>
                        <button type="submit" class="btn btn-primary-sattva">Save State</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
