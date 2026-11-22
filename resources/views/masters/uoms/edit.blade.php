@extends('layouts.app')
@section('title', 'Edit UOM')
@section('content')
    <div class="container-fluid px-0" style="max-width: 650px;">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="page-title">Edit UOM</h2>
                <p class="page-subtitle">Update unit of measurement properties.</p>
            </div>
            <a href="{{ route('masters.uoms.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>

        <div class="card card-sattva">
            <div class="card-sattva-body p-4">
                <form action="{{ route('masters.uoms.update', $uom) }}" method="POST" data-keep-select="1">
                    @csrf @method('PUT')
                    @include('masters.uoms._form', ['uom' => $uom])
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <a href="{{ route('masters.uoms.index') }}" class="btn btn-light">Cancel</a>
                        <button type="button" class="btn btn-primary-sattva"
                            onclick="confirmEdit('Do you want to update this UOM?', this.closest('form'))">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
