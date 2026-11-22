@extends('layouts.app')
@section('title', 'Add New Material')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Add New Material</h2>
            <p class="page-subtitle">Configure material details, usage flags, GST rate, and optional Initial Stock.</p>
        </div>
        <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.materials.store') }}" method="POST" data-keep-status-select="1">
                @csrf
                @include('masters.materials._form')

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.materials.index') }}" class="btn btn-light">Cancel</a>
                    <button type="submit" class="btn btn-outline-success" data-draft-btn="1"
                        onclick="document.getElementById('materialSaveActionInput').value='draft';">
                        <i class="bi bi-file-earmark me-1"></i> Save as Draft
                    </button>
                    <button type="submit" class="btn btn-primary-sattva"
                        onclick="document.getElementById('materialSaveActionInput').value='finalize';">
                        <i class="bi bi-check2-circle me-1"></i> Final Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
