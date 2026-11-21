@extends('layouts.app')
@section('title', 'Edit Stage')
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Stage: {{ $stage->stage_name ?? $stage->name }}</h2>
                <p class="page-subtitle">Update stage rules, parameters and controls.</p>
            </div>
            <a href="{{ route('masters.stages.index') }}" class="btn btn-outline-secondary"><i
                    class="bi bi-arrow-left me-1"></i> Back</a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.stages.update', $stage) }}" method="POST" data-keep-status-select="1">
                    @csrf @method('PUT')
                    @include('masters.stages._form', ['stage' => $stage])

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.stages.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this Stage?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
