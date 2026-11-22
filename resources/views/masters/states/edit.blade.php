@extends('layouts.app')
@section('title', 'Edit State Master')
@section('content')
    <div class="container-fluid px-0" style="max-width: 720px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit State: {{ $state->state_name }}</h2>
                <p class="page-subtitle">Update State Master details (updates do not alter historical snapshots).</p>
            </div>
            <a href="{{ route('masters.states.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.states.update', $state) }}" method="POST" data-keep-select="1">
                    @csrf @method('PUT')
                    @include('masters.states._form', ['state' => $state])
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.states.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this State Master record?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
