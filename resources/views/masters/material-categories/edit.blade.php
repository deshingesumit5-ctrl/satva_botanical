@extends('layouts.app')
@section('title', 'Edit Material Category')
@section('content')
    <div class="container-fluid px-0" style="max-width: 760px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit Material Category</h2>
                <p class="page-subtitle">Update material category configuration and applicability flags.</p>
            </div>
            <a href="{{ route('masters.material-categories.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.material-categories.update', $materialCategory) }}" method="POST" data-keep-select="1">
                    @csrf @method('PUT')
                    @include('masters.material-categories._form', ['materialCategory' => $materialCategory])
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.material-categories.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this Material Category?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
