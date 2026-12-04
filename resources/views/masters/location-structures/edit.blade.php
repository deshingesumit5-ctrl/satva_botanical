@extends('layouts.app')
@section('title', 'Edit Location Structure — ' . $structure->configuration_code)
@section('content')
    <div class="container-fluid px-0">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit {{ $structure->isDraft() ? 'Draft ' : '' }}Structure — {{ $structure->configuration_code }}</h2>
                <p class="page-subtitle">Refine storage hierarchy before confirming and generating physical locations.</p>
            </div>
            <a href="{{ route('masters.location-structures.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.location-structures.update', $structure) }}" method="POST">
                    @csrf
                    @method('PUT')
                    @include('masters.location-structures._form')
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.location-structures.index') }}" class="btn btn-light">Cancel</a>
                        @if($structure->isDraft())
                            <button type="submit" name="save_action" value="draft" data-draft-btn="1" class="btn btn-outline-success">Save Draft</button>
                            <button type="submit" name="save_action" value="activate" data-primary-submit="1" data-confirm-title="Do you want to confirm and activate this location structure?" class="btn btn-primary-sattva">Confirm & Activate</button>
                        @else
                            <button type="submit" name="save_action" value="update" data-primary-submit="1" class="btn btn-primary-sattva">Save Changes</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
