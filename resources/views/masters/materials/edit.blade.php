@extends('layouts.app')
@section('title', 'Edit Material')
@section('content')
<div class="container-fluid px-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="page-title">Edit Material: {{ $material->name }}</h2>
            <p class="page-subtitle">Update material specifications, usage configuration, GST, or Draft Initial Stock.</p>
        </div>
        <a href="{{ route('masters.materials.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card card-sattva">
        <div class="card-sattva-body p-4">
            <form action="{{ route('masters.materials.update', $material) }}" method="POST" data-keep-status-select="1">
                @csrf @method('PUT')
                @include('masters.materials._form', ['material' => $material])

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="{{ route('masters.materials.index') }}" class="btn btn-light">Cancel</a>
                    @if($material->isDraft())
                        <button type="submit" class="btn btn-outline-success" data-draft-btn="1"
                            onclick="document.getElementById('materialSaveActionInput').value='draft'; this.closest('form').dataset.skipConfirm='1';">
                            <i class="bi bi-file-earmark me-1"></i> Save as Draft
                        </button>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="document.getElementById('materialSaveActionInput').value='finalize'; confirmEdit('Do you want to finalize this material?', this.closest('form'))">
                            <i class="bi bi-check2-circle me-1"></i> Final Save &amp; Finalize
                        </button>
                    @else
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="document.getElementById('materialSaveActionInput').value='update'; confirmEdit('Do you want to update this Material?', this.closest('form'))">
                            Save Changes
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
